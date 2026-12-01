<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    /**
     * Three independent fixes, bundled because they all share the same
     * "stop riding on a too-broad permission" shape:
     *
     * 1. My Attendance / My Payroll (self-service) and Leave Request
     *    (view own/create/approve/reject) were gated by tasks.view (held
     *    by nearly every internal role) and attendance.manage - not by
     *    anything Admin could grant or withhold for these screens
     *    specifically. Every role that currently holds tasks.view or
     *    attendance.manage keeps the exact same net access, now via its
     *    own dedicated permission, so nobody loses anything they could
     *    already do; Admin can narrow it per role/user from here on.
     * 2. Payroll had one permission (payroll.view) guarding everything,
     *    including recording/removing a payment and generating/saving a
     *    payroll entry - "View" alone let a user do all of that. Split
     *    into payroll.create/edit/process_payment, granted to whoever
     *    currently holds payroll.view so net access is unchanged;
     *    payroll.delete replaces the old hardcoded Admin-only check on
     *    deleting a whole payroll record and is deliberately NOT granted
     *    to anyone else here, since nobody but Admin could do that before.
     */
    public function up(): void
    {
        $all = [
            'my_attendance.view', 'my_payroll.view',
            'leave_requests.view', 'leave_requests.create', 'leave_requests.approve', 'leave_requests.reject',
            'payroll.create', 'payroll.edit', 'payroll.delete', 'payroll.process_payment',
        ];

        foreach ($all as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $selfServicePerms = ['my_attendance.view', 'my_payroll.view', 'leave_requests.view', 'leave_requests.create'];
        $leaveReviewPerms = ['leave_requests.approve', 'leave_requests.reject'];
        $payrollPerms = ['payroll.create', 'payroll.edit', 'payroll.process_payment'];

        Role::where('guard_name', 'web')->get()->each(function (Role $role) use ($selfServicePerms, $leaveReviewPerms, $payrollPerms) {
            if ($role->hasPermissionTo('tasks.view')) {
                $role->givePermissionTo($selfServicePerms);
            }
            if ($role->hasPermissionTo('attendance.manage')) {
                $role->givePermissionTo($leaveReviewPerms);
            }
            if ($role->hasPermissionTo('payroll.view')) {
                $role->givePermissionTo($payrollPerms);
            }
        });

        // payroll.delete stays off for everyone but Admin (which holds
        // every permission regardless) - matching the hardcoded
        // Admin-only check it replaces.
    }

    public function down(): void
    {
        $all = [
            'my_attendance.view', 'my_payroll.view',
            'leave_requests.view', 'leave_requests.create', 'leave_requests.approve', 'leave_requests.reject',
            'payroll.create', 'payroll.edit', 'payroll.delete', 'payroll.process_payment',
        ];

        Role::where('guard_name', 'web')->get()->each(function (Role $role) use ($all) {
            $role->revokePermissionTo($all);
        });
    }
};
