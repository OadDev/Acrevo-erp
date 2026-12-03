<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    /**
     * The Client name shown on a Work Order's Site Details tab (and in the
     * WO PDF's Site section, the WO API resource, and the Work Orders
     * Excel export) had no permission of its own - anyone who could see
     * the work order at all could see it. Gated behind a new dedicated
     * permission, granted here to whichever roles already hold
     * work_orders.view so nobody's net access changes; Admin can revoke
     * it per role or individual user from here on without touching
     * work_orders.view itself.
     */
    public function up(): void
    {
        Permission::firstOrCreate(['name' => 'work_orders.client_details_view', 'guard_name' => 'web']);

        Role::where('guard_name', 'web')->get()->each(function (Role $role) {
            if ($role->hasPermissionTo('work_orders.view')) {
                $role->givePermissionTo('work_orders.client_details_view');
            }
        });
    }

    public function down(): void
    {
        Role::where('guard_name', 'web')->get()->each(function (Role $role) {
            $role->revokePermissionTo('work_orders.client_details_view');
        });
    }
};
