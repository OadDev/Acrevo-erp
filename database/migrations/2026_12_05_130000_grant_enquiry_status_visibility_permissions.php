<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Status-wise Enquiry visibility: one permission per enquiry status.
     * A user only sees enquiries whose status they hold (role-wise or
     * individually). Every role and user that can already see Enquiries
     * gets all six, so nobody loses access on deploy - Admin can then
     * untick the statuses each role/user shouldn't see.
     */
    private array $statuses = ['new', 'contacted', 'site_visit_scheduled', 'quoted', 'converted', 'lost'];

    public function up(): void
    {
        $names = array_map(fn ($status) => "enquiry_status.{$status}", $this->statuses);

        foreach ($names as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $view = Permission::where('name', 'enquiries.view')->where('guard_name', 'web')->first();

        Role::where('guard_name', 'web')->get()->each(function (Role $role) use ($names, $view) {
            if ($role->name === 'Admin' || ($view && $role->hasPermissionTo($view))) {
                $role->givePermissionTo($names);
            }
        });

        if ($view) {
            foreach ($view->users()->get() as $user) {
                $user->givePermissionTo($names);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'like', 'enquiry_status.%')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
