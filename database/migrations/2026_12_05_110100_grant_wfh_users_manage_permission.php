<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * User-wise WFH gets its own permission. Granted to every role that can
     * already manage the role-wise WFH setting (system_settings.manage), so
     * whoever controls WFH today can also enable it per individual. Not
     * Demo: WFH grants live on the real (main) connection with User, so a
     * demo session must never be able to change real staff's WFH.
     */
    public function up(): void
    {
        Permission::firstOrCreate(['name' => 'wfh_users.manage', 'guard_name' => 'web']);

        Role::where('guard_name', 'web')->get()->each(function (Role $role) {
            if ($role->name === 'Demo') {
                return;
            }

            if ($role->name === 'Admin' || $role->permissions()->where('name', 'system_settings.manage')->exists()) {
                $role->givePermissionTo('wfh_users.manage');
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'wfh_users.manage')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
