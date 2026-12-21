<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Finance had only View and Manage, and the WO Company Ledger had no
     * permission at all (it was hard-wired to the Admin and Finance roles).
     * Both now have separate View / Create / Edit / Remove permissions that
     * can be ticked per role and per user.
     *
     * Nobody gains or loses access on the day this runs:
     *  - whoever held finance.manage (role or individual user) gets
     *    finance.create, finance.edit and finance.remove in its place;
     *  - the Admin and Finance roles get every company_ledger.* permission,
     *    matching who could use the Company Ledger before.
     */
    private const FINANCE_SPLIT = ['finance.create', 'finance.edit', 'finance.remove'];

    private const COMPANY_LEDGER = ['company_ledger.view', 'company_ledger.create', 'company_ledger.edit', 'company_ledger.remove'];

    public function up(): void
    {
        foreach ([...self::FINANCE_SPLIT, ...self::COMPANY_LEDGER, 'finance.view'] as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $manage = Permission::where('name', 'finance.manage')->where('guard_name', 'web')->first();
        if ($manage) {
            foreach ($manage->roles()->get() as $role) {
                $role->givePermissionTo(self::FINANCE_SPLIT);
            }
            foreach ($manage->users()->get() as $user) {
                $user->givePermissionTo(self::FINANCE_SPLIT);
            }
            $manage->delete();
        }

        foreach (['Admin', 'Finance'] as $roleName) {
            Role::where('name', $roleName)->where('guard_name', 'web')->first()?->givePermissionTo(self::COMPANY_LEDGER);
        }

        // Admin always holds every permission.
        Role::where('name', 'Admin')->where('guard_name', 'web')->first()?->givePermissionTo(self::FINANCE_SPLIT);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $manage = Permission::firstOrCreate(['name' => 'finance.manage', 'guard_name' => 'web']);

        foreach (self::FINANCE_SPLIT as $name) {
            $permission = Permission::where('name', $name)->where('guard_name', 'web')->first();
            if (! $permission) {
                continue;
            }
            foreach ($permission->roles()->get() as $role) {
                $role->givePermissionTo($manage);
            }
            foreach ($permission->users()->get() as $user) {
                $user->givePermissionTo($manage);
            }
        }

        Permission::whereIn('name', [...self::FINANCE_SPLIT, ...self::COMPANY_LEDGER])->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
