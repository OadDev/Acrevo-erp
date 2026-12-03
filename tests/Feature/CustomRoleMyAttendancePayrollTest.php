<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Covers the actual complaint: My Attendance/My Payroll and HR > Attendance
 * were gated by a hardcoded tasks.view permission plus a hardcoded role-name
 * list (Employee::STAFF_ROLES) respectively - no permission a custom role
 * (e.g. "Project Manager") was granted could unlock either one, and the
 * custom role's employees never showed up in HR Attendance's staff list.
 * Both are now permission-driven, via the new my_attendance.view/
 * my_payroll.view permissions.
 */
class CustomRoleMyAttendancePayrollTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $this->seed(DepartmentSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $admin = User::create([
            'name' => 'Admin', 'email' => 'admin+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);
        $admin->syncRoles(['Admin']);

        return $admin;
    }

    private function projectManager(User $admin, array $permissions): User
    {
        $role = Role::create(['name' => 'Project Manager', 'guard_name' => 'web']);
        $role->syncPermissions($permissions);

        $this->actingAs($admin)->post('/admin/users', [
            'name' => 'PM Person', 'email' => 'pm+'.uniqid().'@example.com',
            'department_id' => Department::first()->id, 'role' => 'Project Manager',
        ])->assertRedirect();

        return User::where('name', 'PM Person')->firstOrFail();
    }

    public function test_a_custom_role_granted_my_attendance_and_my_payroll_gets_a_linked_employee_and_sees_self_service(): void
    {
        $admin = $this->admin();
        $pm = $this->projectManager($admin, ['my_attendance.view', 'my_payroll.view']);

        $this->assertNotNull($pm->employee, 'Granting my_attendance.view/my_payroll.view should auto-link an Employee record, same as a default staff role.');

        $this->actingAs($pm)->get('/dashboard')
            ->assertOk()
            ->assertSee('My Attendance')
            ->assertSee("This Month's Payroll", false);

        $this->actingAs($pm)->get('/my-attendance')->assertOk();
        $this->actingAs($pm)->get('/my-payroll')->assertOk();
    }

    public function test_a_custom_role_without_my_attendance_or_my_payroll_gets_neither_an_employee_nor_self_service(): void
    {
        $admin = $this->admin();
        $pm = $this->projectManager($admin, ['tasks.view']);

        $this->assertNull($pm->employee, 'A permission unrelated to My Attendance/My Payroll should not auto-link an Employee record.');

        $this->actingAs($pm)->get('/dashboard')->assertOk()->assertDontSee('My Attendance');
        $this->actingAs($pm)->get('/my-attendance')->assertForbidden();
        $this->actingAs($pm)->get('/my-payroll')->assertForbidden();
    }

    public function test_a_custom_roles_employees_appear_in_the_hr_attendance_staff_list_and_can_be_marked(): void
    {
        $admin = $this->admin();
        $pm = $this->projectManager($admin, ['my_attendance.view', 'my_payroll.view']);

        $response = $this->actingAs($admin)->get('/attendance');
        $response->assertOk()->assertSee('PM Person');

        $response = $this->actingAs($admin)->post('/attendance', [
            'date' => now()->toDateString(),
            'attendance' => [$pm->employee->id => 'present'],
            'salary' => [$pm->employee->id => 500],
        ]);
        $response->assertRedirect();

        $this->assertDatabaseHas('attendances', [
            'employee_id' => $pm->employee->id, 'status' => 'present', 'salary' => 500,
        ]);
    }

    public function test_a_custom_role_without_the_permissions_does_not_appear_in_the_hr_attendance_staff_list(): void
    {
        $admin = $this->admin();
        $pm = $this->projectManager($admin, ['assigned_work.view']);

        $this->actingAs($admin)->get('/attendance')->assertOk()->assertDontSee('PM Person');
    }

    /**
     * Worker also holds my_attendance.view/my_payroll.view (for its own
     * self-service dashboard/pages), but must stay out of this staff list -
     * its attendance is entered exclusively via a work order's Measurement
     * Book, and showing up here too would let HR overwrite that record from
     * an unrelated screen.
     */
    public function test_worker_keeps_self_service_access_but_still_does_not_appear_in_the_hr_attendance_staff_list(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/admin/users', [
            'name' => 'Ravi Kumar', 'email' => 'ravi+'.uniqid().'@example.com', 'role' => 'Worker',
        ])->assertRedirect();
        $worker = User::where('name', 'Ravi Kumar')->firstOrFail();

        $this->assertTrue($worker->can('my_attendance.view'));
        $this->actingAs($worker)->get('/my-attendance')->assertOk();

        $this->assertFalse(Employee::staff()->pluck('id')->contains($worker->employee->id));
        $this->actingAs($admin)->get('/attendance')->assertOk()->assertDontSee('Ravi Kumar');
    }
}
