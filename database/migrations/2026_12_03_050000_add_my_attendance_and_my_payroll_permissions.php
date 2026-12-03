<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    /**
     * Grants the new My Attendance / My Payroll permissions directly to
     * existing production roles (rather than re-running the full seeder,
     * which would wipe any role customization already made in production).
     *
     * The self-service "My Attendance" and "My Payroll" dashboard widget
     * and routes were previously gated by the unrelated 'tasks.view'
     * permission (held by nearly every role) combined with an Employee
     * record existing - itself driven by a hardcoded role-name list
     * (Employee::STAFF_ROLES) rather than any permission. That meant a
     * newly created custom role could never get these sections to appear,
     * however its permissions were configured, and HR's Attendance staff
     * list/filter (Employee::scopeStaff()) was likewise locked to that same
     * hardcoded list of role names.
     *
     * This introduces two independently grantable permissions and grants
     * them only to the roles that already see these sections today via the
     * old tasks.view + STAFF_ROLES combination: Admin, Sales, HR, Executive
     * Team Leader, Worker, QC Officer, Finance - so net access for existing
     * roles is unchanged, while any custom role can now be granted either
     * permission directly to get the same behavior.
     *
     * Marketing, Management, and Auditor are deliberately NOT granted
     * these - they only have an Employee record so Leave Request has
     * something to link to (see the 2026_09_02 backfill migrations), and
     * were never part of Employee::STAFF_ROLES / HR's staff Attendance
     * scope; their incidental self-service page access under the old
     * tasks.view gate was a side effect of that gate being too broad, not
     * a deliberate feature of their role.
     */
    private array $permissions = [
        'my_attendance.view', 'my_payroll.view',
    ];

    public function up(): void
    {
        foreach ($this->permissions as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        foreach (['Admin', 'Sales', 'HR', 'Executive Team Leader', 'Worker', 'QC Officer', 'Finance'] as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if ($role) {
                $role->givePermissionTo($this->permissions);
            }
        }
    }

    public function down(): void
    {
        Role::where('guard_name', 'web')->get()->each(function (Role $role) {
            $role->revokePermissionTo($this->permissions);
        });
    }
};
