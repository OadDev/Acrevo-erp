<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    /**
     * Internal Approval Requests is a new, separate module from the
     * existing (work-order-scoped) Approval Requests - any employee can
     * send one to a specific colleague for a non-work-order matter, and
     * that colleague can Approve / Reject / request Modification on it.
     * Six independently grantable permissions, same split pattern as
     * every other module this session has touched: View (the oversight
     * list, for Admin/managers), Create-Apply (send one), Approve,
     * Modify (send it back for changes), Reject, and Remove.
     *
     * Every internal (non-Client) role gets the first five by default -
     * this is meant to be usable company-wide, not gated per role - while
     * Remove (permanently deleting someone else's request, as opposed to
     * withdrawing your own pending one, which only needs Create-Apply) is
     * Admin-only, same as every other module's delete permission in this
     * app.
     */
    private array $permissions = [
        'internal_approval_requests.view', 'internal_approval_requests.create_apply',
        'internal_approval_requests.approve', 'internal_approval_requests.modify', 'internal_approval_requests.reject',
    ];

    private array $removePermission = ['internal_approval_requests.remove'];

    public function up(): void
    {
        foreach ([...$this->permissions, ...$this->removePermission] as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        foreach (['Admin', 'Sales', 'Marketing', 'HR', 'Executive Team Leader', 'Worker', 'QC Officer', 'Finance', 'Management', 'Legal', 'Auditor', 'Sub Contractor', 'Demo'] as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if ($role) {
                $role->givePermissionTo($this->permissions);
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
        Role::where('guard_name', 'web')->get()->each(function (Role $role) {
            $role->revokePermissionTo([...$this->permissions, ...$this->removePermission]);
        });
    }
};
