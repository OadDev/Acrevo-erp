<?php

namespace Tests\Feature;

use App\Exports\PayrollExport;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Employee Payroll and WO Workers Payroll are independent sections with
 * their own View/Create/Edit/Delete/Payment permissions. A role given only
 * Worker Payroll must never reach an employee's salary - not via the page,
 * the menu, a PDF, a hand-typed employee_id, a payroll id in the URL or the
 * Reports export.
 */
class SeparateWorkerEmployeePayrollPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private function seedBase(): void
    {
        $this->seed(DepartmentSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $this->admin = User::create([
            'name' => 'Admin', 'email' => 'admin+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);
        $this->admin->syncRoles(['Admin']);
    }

    private function staffUser(string $role, string $name): User
    {
        $this->actingAs($this->admin)->post('/admin/users', [
            'name' => $name, 'email' => strtolower(str_replace(' ', '', $name)).'+'.uniqid().'@example.com', 'role' => $role,
        ])->assertRedirect();

        return User::where('name', $name)->firstOrFail();
    }

    private function userInCustomRole(string $roleName, array $permissions, string $name): User
    {
        Role::findOrCreate($roleName, 'web')->syncPermissions($permissions);
        $user = User::create([
            'name' => $name, 'email' => strtolower(str_replace(' ', '', $name)).'+'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'department_id' => Department::first()->id, 'is_active' => true,
        ]);
        $user->syncRoles([$roleName]);

        return $user;
    }

    private function worker(string $name = 'Site Worker'): Employee
    {
        return Employee::create([
            'employee_code' => 'EMP-'.uniqid(), 'name' => $name, 'status' => 'active',
            'department_id' => Department::first()->id, 'employment_type' => 'permanent',
            'salary_type' => 'daily', 'created_by' => $this->admin->id,
        ]);
    }

    private function payrollFor(Employee $employee, float $net): Payroll
    {
        return Payroll::create([
            'employee_id' => $employee->id, 'month' => now()->month, 'year' => now()->year,
            'basic_salary' => $net, 'net_salary' => $net, 'status' => 'pending', 'processed_by' => $this->admin->id,
        ]);
    }

    public function test_worker_payroll_only_role_cannot_see_or_touch_employee_salaries(): void
    {
        $this->seedBase();
        $hr = $this->staffUser('HR', 'Confidential Hr');
        $worker = $this->worker();
        $employeePayroll = $this->payrollFor($hr->employee, 87654.00);
        $workerPayroll = $this->payrollFor($worker, 12345.00);

        $wages = $this->userInCustomRole('Site Accountant', [
            'worker_payroll.view', 'worker_payroll.create', 'worker_payroll.edit', 'worker_payroll.delete', 'worker_payroll.payment',
            'reports.view',
        ], 'Wages Clerk');

        // Worker Payroll works...
        $this->actingAs($wages)->get('/payroll')->assertOk()->assertSee('Site Worker')->assertSee('12,345.00')
            ->assertDontSee('Confidential Hr')->assertDontSee('87,654.00');
        $this->actingAs($wages)->get(route('payroll.pdf', $workerPayroll))->assertOk();
        $this->actingAs($wages)->post(route('payroll.record-payment', $workerPayroll), ['amount' => 100])->assertRedirect();

        // ...but nothing on the employee side is reachable.
        $this->actingAs($wages)->get('/dashboard')->assertOk()->assertSee('WO Workers Payroll')->assertDontSee('Employee Payroll');
        $this->actingAs($wages)->get('/payroll/employees')->assertForbidden();
        $this->actingAs($wages)->get(route('payroll.pdf', $employeePayroll))->assertForbidden();
        $this->actingAs($wages)->post(route('payroll.record-payment', $employeePayroll), ['amount' => 100])->assertForbidden();
        $this->actingAs($wages)->delete(route('payroll.destroy', $employeePayroll))->assertForbidden();
        $this->actingAs($wages)->post('/payroll', [
            'employee_id' => $hr->employee->id, 'month' => now()->month, 'year' => now()->year, 'basic_salary' => 1,
        ])->assertForbidden();
        $this->actingAs($wages)->post('/payroll/generate-from-attendance', [
            'employee_id' => $hr->employee->id, 'month' => now()->month, 'year' => now()->year,
        ])->assertForbidden();

        $this->assertSame(87654.0, (float) $employeePayroll->fresh()->net_salary);
        $this->assertSame(0.0, (float) $employeePayroll->fresh()->paid_amount);
        $this->assertDatabaseHas('payrolls', ['id' => $employeePayroll->id]);

        // The Reports payroll export only carries worker rows.
        $export = new PayrollExport(now()->month, now()->year, ['worker']);
        $names = $export->collection()->pluck(1)->all();
        $this->assertSame(['Site Worker'], $names);
        $this->actingAs($wages)->get(route('reports.payroll.export'))->assertOk();
    }

    public function test_employee_payroll_only_role_cannot_reach_worker_payroll(): void
    {
        $this->seedBase();
        $hr = $this->staffUser('HR', 'Some Hr');
        $worker = $this->worker();
        $workerPayroll = $this->payrollFor($worker, 5000);
        $employeePayroll = $this->payrollFor($hr->employee, 50000);

        $hrAccounts = $this->userInCustomRole('HR Accounts', ['employee_payroll.view', 'employee_payroll.payment'], 'Hr Accounts');

        $this->actingAs($hrAccounts)->get('/payroll/employees')->assertOk()->assertSee('Some Hr');
        $this->actingAs($hrAccounts)->get('/payroll')->assertForbidden();
        $this->actingAs($hrAccounts)->get(route('payroll.report.pdf'))->assertForbidden();
        $this->actingAs($hrAccounts)->get(route('payroll.pdf', $workerPayroll))->assertForbidden();

        $this->actingAs($hrAccounts)->post(route('payroll.record-payment', $employeePayroll), ['amount' => 1000])->assertRedirect();
        // Payment alone doesn't grant Create/Edit/Delete.
        $this->actingAs($hrAccounts)->delete(route('payroll.destroy', $employeePayroll))->assertForbidden();
        $this->actingAs($hrAccounts)->post('/payroll', [
            'employee_id' => $hr->employee->id, 'month' => now()->month, 'year' => now()->year, 'basic_salary' => 1,
        ])->assertForbidden();
    }

    public function test_an_executive_team_leaders_salary_is_employee_payroll_not_worker_payroll(): void
    {
        $this->seedBase();
        $leader = $this->staffUser('Executive Team Leader', 'Team Leader Tom');
        $payroll = $this->payrollFor($leader->employee, 40000);
        $wages = $this->userInCustomRole('Site Accountant', ['worker_payroll.view', 'worker_payroll.payment'], 'Wages Clerk');

        $this->assertSame(['employee'], $leader->employee->payrollSections());
        $this->actingAs($wages)->get('/payroll')->assertOk()->assertDontSee('Team Leader Tom');
        $this->actingAs($wages)->get(route('payroll.pdf', $payroll))->assertForbidden();
        $this->actingAs($this->admin)->get('/payroll/employees')->assertOk()->assertSee('Team Leader Tom');
    }

    public function test_existing_roles_keep_both_sections_and_each_is_separately_editable_per_role_and_user(): void
    {
        $this->seedBase();

        foreach (['view', 'create', 'edit', 'payment'] as $action) {
            $this->assertTrue(Role::findByName('HR')->hasPermissionTo("employee_payroll.{$action}"));
            $this->assertTrue(Role::findByName('HR')->hasPermissionTo("worker_payroll.{$action}"));
        }
        $this->assertFalse(Role::findByName('HR')->hasPermissionTo('employee_payroll.delete'));
        $this->assertTrue(Role::findByName('Admin')->hasPermissionTo('worker_payroll.delete'));

        // Admin can give one person Worker Payroll on top of their role.
        $sales = $this->staffUser('Sales', 'Sales Sam');
        $this->actingAs($this->admin)->put(route('admin.users.permissions.update', $sales), ['permissions' => ['worker_payroll.view']])->assertRedirect();
        $this->actingAs($sales)->get('/payroll')->assertOk();
        $this->actingAs($sales)->get('/payroll/employees')->assertForbidden();

        // The role editor lists both sections' tickboxes.
        $this->actingAs($this->admin)->get(route('admin.roles.create'))->assertOk()
            ->assertSee('employee_payroll.view')->assertSee('worker_payroll.payment');
    }
}
