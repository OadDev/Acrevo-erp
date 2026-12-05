<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Sir reported that an employee assigned to a newly created custom role
 * doesn't show up in HR > Attendance, and that My Attendance/My Payroll/
 * Leave Request/Payroll permissions were all bundled too coarsely (e.g.
 * Payroll View alone let a user record/remove payments). Covers both: a
 * custom role's employee now shows up in Attendance/Payroll like any other
 * staff role, and the four modules now have their own independently
 * grantable permissions instead of riding on tasks.view/attendance.manage/
 * payroll.view.
 */
class CustomRoleAttendancePayrollLeaveTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $this->seed(\Database\Seeders\DepartmentSeeder::class);
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);

        $admin = User::create([
            'name' => 'Admin', 'email' => 'admin+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);
        $admin->syncRoles(['Admin']);

        return $admin;
    }

    private function userWithOnly(array $permissions, string $name = 'Limited User'): User
    {
        $this->seed(\Database\Seeders\DepartmentSeeder::class);

        $user = User::create([
            'name' => $name, 'email' => strtolower(str_replace(' ', '', $name)).'+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);
        $user->givePermissionTo($permissions);

        return $user;
    }

    public function test_an_employee_on_a_brand_new_custom_role_appears_in_hr_attendance(): void
    {
        $admin = $this->admin();
        Role::create(['name' => 'Site Coordinator', 'guard_name' => 'web']);

        $this->actingAs($admin)->post('/admin/users', [
            'name' => 'Coordinator Carl', 'email' => 'carl+'.uniqid().'@example.com', 'role' => 'Site Coordinator',
        ])->assertRedirect();

        $user = User::where('name', 'Coordinator Carl')->firstOrFail();

        $this->assertNotNull($user->fresh()->employee, 'A custom role must still get a linked Employee record.');
        $this->assertTrue(Employee::staff()->pluck('id')->contains($user->employee->id));

        $this->actingAs($admin)->get('/attendance')->assertOk()->assertSee('Coordinator Carl');
    }

    public function test_my_attendance_and_my_payroll_are_independently_grantable(): void
    {
        $withoutEither = $this->userWithOnly([], 'No Self Service');
        $withAttendanceOnly = $this->userWithOnly(['my_attendance.view'], 'Attendance Only');
        $withPayrollOnly = $this->userWithOnly(['my_payroll.view'], 'Payroll Only');

        $this->actingAs($withoutEither)->get('/my-attendance')->assertForbidden();
        $this->actingAs($withoutEither)->get('/my-payroll')->assertForbidden();

        $this->actingAs($withAttendanceOnly)->get('/my-attendance')->assertOk();
        $this->actingAs($withAttendanceOnly)->get('/my-payroll')->assertForbidden();

        $this->actingAs($withPayrollOnly)->get('/my-payroll')->assertOk();
        $this->actingAs($withPayrollOnly)->get('/my-attendance')->assertForbidden();
    }

    public function test_leave_approve_and_reject_are_independently_grantable(): void
    {
        $this->seed(\Database\Seeders\DepartmentSeeder::class);

        $employee = Employee::create([
            'employee_code' => 'EMP-'.uniqid(), 'name' => 'Needs Leave', 'status' => 'active',
            'department_id' => Department::first()->id, 'employment_type' => 'permanent',
        ]);

        $approverOnly = $this->userWithOnly(['leave_requests.approve'], 'Approver Only');
        $rejecterOnly = $this->userWithOnly(['leave_requests.reject'], 'Rejecter Only');

        $leaveRequest = \App\Models\LeaveRequest::create([
            'employee_id' => $employee->id, 'type' => 'casual',
            'from_date' => now()->addDay(), 'to_date' => now()->addDays(2),
            'status' => 'pending', 'created_by' => $approverOnly->id,
        ]);

        $this->actingAs($rejecterOnly)->post("/leave-requests/{$leaveRequest->id}/review", ['status' => 'approved'])
            ->assertForbidden();

        $leaveRequest2 = \App\Models\LeaveRequest::create([
            'employee_id' => $employee->id, 'type' => 'casual',
            'from_date' => now()->addDay(), 'to_date' => now()->addDays(2),
            'status' => 'pending', 'created_by' => $approverOnly->id,
        ]);

        $this->actingAs($approverOnly)->post("/leave-requests/{$leaveRequest2->id}/review", ['status' => 'rejected'])
            ->assertForbidden();

        $this->actingAs($approverOnly)->post("/leave-requests/{$leaveRequest->id}/review", ['status' => 'approved'])
            ->assertRedirect();
        $this->assertSame('approved', $leaveRequest->fresh()->status);

        $this->actingAs($rejecterOnly)->post("/leave-requests/{$leaveRequest2->id}/review", ['status' => 'rejected'])
            ->assertRedirect();
        $this->assertSame('rejected', $leaveRequest2->fresh()->status);
    }

    public function test_payroll_view_alone_cannot_create_edit_delete_or_process_payments(): void
    {
        $viewOnly = $this->userWithOnly(['worker_payroll.view'], 'Payroll Viewer');
        $employee = Employee::create([
            'employee_code' => 'EMP-'.uniqid(), 'name' => 'Paid Person', 'status' => 'active',
            'department_id' => Department::first()->id, 'employment_type' => 'permanent',
        ]);

        // An employee record with no login is a WO worker - Worker Payroll.
        $this->actingAs($viewOnly)->get('/payroll')->assertOk();

        $this->actingAs($viewOnly)->post('/payroll', [
            'employee_id' => $employee->id, 'month' => now()->month, 'year' => now()->year, 'basic_salary' => 10000,
        ])->assertForbidden();

        $payroll = Payroll::create([
            'employee_id' => $employee->id, 'month' => now()->month, 'year' => now()->year,
            'basic_salary' => 10000, 'net_salary' => 10000, 'status' => 'pending', 'processed_by' => $viewOnly->id,
        ]);

        $this->actingAs($viewOnly)->post("/payroll/{$payroll->id}/record-payment", ['amount' => 100])
            ->assertForbidden();

        $this->actingAs($viewOnly)->delete("/payroll/{$payroll->id}")->assertForbidden();

        // Editing an existing payroll entry needs worker_payroll.edit
        // specifically, not worker_payroll.create.
        $createOnly = $this->userWithOnly(['worker_payroll.view', 'worker_payroll.create'], 'Payroll Creator');
        $this->actingAs($createOnly)->post('/payroll', [
            'employee_id' => $employee->id, 'month' => now()->month, 'year' => now()->year, 'basic_salary' => 12000,
        ])->assertForbidden();

        $editor = $this->userWithOnly(['worker_payroll.view', 'worker_payroll.edit'], 'Payroll Editor');
        $this->actingAs($editor)->post('/payroll', [
            'employee_id' => $employee->id, 'month' => now()->month, 'year' => now()->year, 'basic_salary' => 12000,
        ])->assertRedirect();
        $this->assertSame(12000.0, (float) $payroll->fresh()->basic_salary);
    }

    public function test_payroll_create_permission_covers_a_brand_new_period_but_not_editing_an_existing_one(): void
    {
        $createOnly = $this->userWithOnly(['worker_payroll.view', 'worker_payroll.create'], 'Payroll Creator Two');
        $employee = Employee::create([
            'employee_code' => 'EMP-'.uniqid(), 'name' => 'New Payee', 'status' => 'active',
            'department_id' => Department::first()->id, 'employment_type' => 'permanent',
        ]);

        $this->actingAs($createOnly)->post('/payroll', [
            'employee_id' => $employee->id, 'month' => now()->month, 'year' => now()->year, 'basic_salary' => 9000,
        ])->assertRedirect();

        $this->assertDatabaseHas('payrolls', ['employee_id' => $employee->id, 'basic_salary' => 9000]);
    }
}
