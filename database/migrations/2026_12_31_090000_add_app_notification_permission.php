<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * "App Notification" (notifications.receive): whether a user gets ERP
     * in-app notifications at all. Tickable per role and per user, and
     * independent of every other permission. Every existing role gets it,
     * so nobody stops receiving the notifications they get today.
     */
    public function up(): void
    {
        $permission = Permission::firstOrCreate(['name' => 'notifications.receive', 'guard_name' => 'web']);

        foreach (Role::where('guard_name', 'web')->get() as $role) {
            $role->givePermissionTo($permission);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'notifications.receive')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
