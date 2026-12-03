<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    /**
     * Payment Approval Request - any employee can raise one (for a Work
     * Order, a Site in general, or a company expense tied to neither),
     * but only Admin/Management decide it (Approve/Reject/Request
     * Clarification), per the brief ("sent to Admin/Management"). Finance
     * additionally gets Mark as Paid, since they're the ones who actually
     * disburse the payment once it's approved - deciding whether to pay
     * and recording that it was paid are independently grantable.
     */
    private array $broadPermissions = ['payment_approval_requests.view', 'payment_approval_requests.create'];

    private array $reviewPermissions = [
        'payment_approval_requests.approve', 'payment_approval_requests.reject', 'payment_approval_requests.request_clarification',
    ];

    private array $markPaidPermission = ['payment_approval_requests.mark_paid'];

    private array $removePermission = ['payment_approval_requests.remove'];

    public function up(): void
    {
        foreach ([...$this->broadPermissions, ...$this->reviewPermissions, ...$this->markPaidPermission, ...$this->removePermission] as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        foreach (['Admin', 'Sales', 'Marketing', 'HR', 'Executive Team Leader', 'Worker', 'QC Officer', 'Finance', 'Management', 'Legal', 'Auditor', 'Sub Contractor', 'Demo'] as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if ($role) {
                $role->givePermissionTo($this->broadPermissions);
            }
        }

        foreach (['Admin', 'Management', 'Demo'] as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if ($role) {
                $role->givePermissionTo($this->reviewPermissions);
            }
        }

        foreach (['Admin', 'Finance', 'Demo'] as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if ($role) {
                $role->givePermissionTo($this->markPaidPermission);
            }
        }

        foreach (['Admin', 'Demo'] as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if ($role) {
                $role->givePermissionTo($this->removePermission);
            }
        }
    }

    public function down(): void
    {
        $all = [...$this->broadPermissions, ...$this->reviewPermissions, ...$this->markPaidPermission, ...$this->removePermission];

        Role::where('guard_name', 'web')->get()->each(function (Role $role) use ($all) {
            $role->revokePermissionTo($all);
        });
    }
};
