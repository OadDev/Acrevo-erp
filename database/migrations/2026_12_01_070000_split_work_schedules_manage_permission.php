<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    /**
     * work_schedules.manage bundled adding a work, editing/reordering one,
     * and removing one into a single tickbox. Split into Create/Edit/
     * Remove so Admin can grant e.g. a Project Manager the ability to
     * correct scheduled days/end dates without also handing them the
     * ability to delete a work item - independently grantable per role or
     * individual user, same as every other split permission in this app.
     * Granted here only to whichever roles already hold work_schedules.
     * manage (today, nobody but Admin), so nobody's net access changes.
     */
    public function up(): void
    {
        $all = ['work_schedules.create', 'work_schedules.edit', 'work_schedules.remove'];

        foreach ($all as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        Role::where('guard_name', 'web')->get()->each(function (Role $role) use ($all) {
            if ($role->hasPermissionTo('work_schedules.manage')) {
                $role->givePermissionTo($all);
            }
        });
    }

    public function down(): void
    {
        $all = ['work_schedules.create', 'work_schedules.edit', 'work_schedules.remove'];

        Role::where('guard_name', 'web')->get()->each(function (Role $role) use ($all) {
            $role->revokePermissionTo($all);
        });
    }
};
