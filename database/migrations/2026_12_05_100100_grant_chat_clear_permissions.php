<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Replaces the single conversations.clear permission (which only ever
     * appeared on the Work Order Discussion, and hard-deleted every message
     * and attachment) with one Clear Chat permission per chat module, plus
     * Admin-side permissions to review and restore what was cleared.
     *
     * Whoever held conversations.clear keeps being able to clear every
     * chat module, so nobody's net access shrinks. Admin gets everything.
     */
    private array $clearPermissions = [
        'chat_clear.direct_chat',
        'chat_clear.group_chat',
        'chat_clear.work_order_discussion',
        'chat_clear.client_discussion',
        'chat_clear.enquiry_discussion',
        'chat_clear.quotation_discussion',
        'chat_clear.site_discussion',
        'chat_clear.task_discussion',
        'chat_clear.employee_discussion',
        'chat_clear.ticket_discussion',
        'chat_clear.approval_request_discussion',
    ];

    private array $auditPermissions = [
        'chat_clear.history_view',
        'chat_clear.restore',
    ];

    public function up(): void
    {
        foreach ([...$this->clearPermissions, ...$this->auditPermissions] as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $legacy = Permission::where('name', 'conversations.clear')->where('guard_name', 'web')->first();

        Role::where('guard_name', 'web')->get()->each(function (Role $role) use ($legacy) {
            if ($role->name === 'Admin') {
                $role->givePermissionTo([...$this->clearPermissions, ...$this->auditPermissions]);

                return;
            }

            if ($legacy && $role->hasPermissionTo($legacy)) {
                $role->givePermissionTo($this->clearPermissions);
            }
        });

        if ($legacy) {
            // Individual users granted the old permission directly keep the
            // same reach too.
            foreach ($legacy->users()->get() as $user) {
                $user->givePermissionTo($this->clearPermissions);
            }

            $legacy->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $legacy = Permission::firstOrCreate(['name' => 'conversations.clear', 'guard_name' => 'web']);

        Role::where('guard_name', 'web')->get()->each(function (Role $role) use ($legacy) {
            if ($role->hasPermissionTo('chat_clear.work_order_discussion')) {
                $role->givePermissionTo($legacy);
            }
        });

        Permission::whereIn('name', [...$this->clearPermissions, ...$this->auditPermissions])->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
