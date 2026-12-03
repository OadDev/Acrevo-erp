<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    /**
     * Enabling only enquiries.view used to also grant full create/edit/
     * delete on Enquiries (now split into enquiries.create/.edit, and
     * enquiries.delete wired up to the Enquiry Delete button/route
     * instead of being hardcoded to Admin-only), and the Clients menu/
     * New Client button with no permission of their own (now gated by
     * clients.view/clients.create). Clients.view/create are granted here
     * to whichever roles already hold enquiries.view so nobody's net
     * Clients access changes on deploy. enquiries.delete is revoked from
     * every non-Admin role first - Sales held it incidentally via its
     * 'sales' => '*' wildcard, but the Enquiry Delete button/route has
     * always been hardcoded to Admin-only, so only Admin should keep it
     * now that it's actually enforced; Admin can grant it to any role or
     * user from here on.
     */
    public function up(): void
    {
        Permission::firstOrCreate(['name' => 'clients.view', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'clients.create', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'enquiries.delete', 'guard_name' => 'web']);

        Role::where('guard_name', 'web')->get()->each(function (Role $role) {
            if ($role->hasPermissionTo('enquiries.view')) {
                $role->givePermissionTo(['clients.view', 'clients.create']);
            }

            if ($role->name !== 'Admin' && $role->hasPermissionTo('enquiries.delete')) {
                $role->revokePermissionTo('enquiries.delete');
            }
        });
    }

    public function down(): void
    {
        Role::where('guard_name', 'web')->get()->each(function (Role $role) {
            $role->revokePermissionTo(['clients.view', 'clients.create']);
        });
    }
};
