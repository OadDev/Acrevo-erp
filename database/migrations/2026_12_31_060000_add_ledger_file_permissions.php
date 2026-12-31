<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Old ledger files (Excel/CSV/PDF) can now be attached to a WO's Site
     * Ledger and Company Ledger. Viewing/downloading them follows the
     * ledger's existing View permission; uploading and removing get their
     * own permissions, tickable per role and per user. To start with,
     * whoever can add ledger entries can upload files and whoever can
     * remove entries can remove files (roles and individual users alike).
     */
    private const MAP = [
        'wo_ledger.create' => 'wo_ledger.files_upload',
        'wo_ledger.delete' => 'wo_ledger.files_remove',
        'company_ledger.create' => 'company_ledger.files_upload',
        'company_ledger.remove' => 'company_ledger.files_remove',
    ];

    public function up(): void
    {
        foreach (self::MAP as $from => $to) {
            $new = Permission::firstOrCreate(['name' => $to, 'guard_name' => 'web']);
            $old = Permission::where('name', $from)->where('guard_name', 'web')->first();
            if (! $old) {
                continue;
            }
            foreach ($old->roles()->get() as $role) {
                $role->givePermissionTo($new);
            }
            foreach ($old->users()->get() as $user) {
                $user->givePermissionTo($new);
            }
        }

        Role::where('name', 'Admin')->where('guard_name', 'web')->first()?->givePermissionTo(array_values(self::MAP));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', array_values(self::MAP))->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
