<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Employee Payroll and WO Workers Payroll were one section behind one
     * set of payroll.* permissions, so anyone given worker wages could also
     * see every employee's salary. They're now two independent sections,
     * each with View, Create, Edit, Delete and Payment.
     *
     * Every role and individual user keeps exactly the access they had:
     * each old payroll.* permission is replaced by the matching permission
     * in BOTH new sections. Admin can then narrow a role to one section.
     */
    private const MAP = [
        'payroll.view' => 'view',
        'payroll.create' => 'create',
        'payroll.edit' => 'edit',
        'payroll.delete' => 'delete',
        'payroll.process_payment' => 'payment',
    ];

    private const SECTIONS = ['employee_payroll', 'worker_payroll'];

    public function up(): void
    {
        foreach (self::SECTIONS as $section) {
            foreach (self::MAP as $action) {
                Permission::firstOrCreate(['name' => "{$section}.{$action}", 'guard_name' => 'web']);
            }
        }

        foreach (self::MAP as $old => $action) {
            $legacy = Permission::where('name', $old)->where('guard_name', 'web')->first();
            $replacements = array_map(fn ($section) => "{$section}.{$action}", self::SECTIONS);

            if ($legacy) {
                foreach ($legacy->roles()->get() as $role) {
                    $role->givePermissionTo($replacements);
                }
                foreach ($legacy->users()->get() as $user) {
                    $user->givePermissionTo($replacements);
                }
                $legacy->delete();
            }
        }

        // Admin always holds every permission.
        Role::where('name', 'Admin')->where('guard_name', 'web')->first()
            ?->givePermissionTo(collect(self::SECTIONS)->crossJoin(array_values(self::MAP))->map(fn ($pair) => implode('.', $pair))->all());

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach (self::MAP as $old => $action) {
            $legacy = Permission::firstOrCreate(['name' => $old, 'guard_name' => 'web']);

            foreach (self::SECTIONS as $section) {
                $permission = Permission::where('name', "{$section}.{$action}")->first();
                if (! $permission) {
                    continue;
                }
                foreach ($permission->roles()->get() as $role) {
                    $role->givePermissionTo($legacy);
                }
                foreach ($permission->users()->get() as $user) {
                    $user->givePermissionTo($legacy);
                }
            }
        }

        foreach (self::SECTIONS as $section) {
            Permission::where('name', 'like', "{$section}.%")->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
