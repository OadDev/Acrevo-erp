<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;

return new class extends Migration
{
    /**
     * Site Visit and Quotation each had a single *.view permission that
     * also covered create/edit/complete/send/approve/reject/revise and
     * (modulo the hardcoded Admin-only check) remove. View is now
     * strictly read-only, with each action behind its own permission.
     * site_visits.create/.edit and quotations.create/.edit/.send/.approve
     * already existed and are already granted per role exactly where
     * intended (e.g. Sales has them, Marketing is deliberately scoped to
     * site_visits.view only) - only the route/controller enforcement was
     * missing, so no role's permissions need to change here.
     * site_visits.delete/quotations.delete are brand new and, like
     * enquiries.delete before them, stay Admin-only by default (Admin
     * holds every permission already) rather than being granted to
     * anyone who happens to hold the matching wildcard group.
     */
    public function up(): void
    {
        Permission::firstOrCreate(['name' => 'site_visits.delete', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'quotations.delete', 'guard_name' => 'web']);
    }

    public function down(): void
    {
        Permission::where('name', 'site_visits.delete')->delete();
        Permission::where('name', 'quotations.delete')->delete();
    }
};
