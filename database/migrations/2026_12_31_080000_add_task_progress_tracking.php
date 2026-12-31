<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Daily progress on Common and Calendar Tasks: a work stage (Not
     * Started / Initiated / In Progress / On Hold / Completed), the current
     * percentage, when it was first started and last updated, and a
     * never-overwritten history of every update (with remarks and
     * evidence files). A task only becomes Completed (and goes to its
     * verifier) when progress reaches 100%.
     *
     * Existing tasks: already submitted/verified ones are 100% Completed;
     * the rest start as Not Started at 0%. Correcting someone's submitted
     * progress records is a new permission, tasks.progress_manage, given
     * to Admin and every role that can manage tasks (tasks.manage).
     */
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->string('progress_status', 20)->default('not_started')->after('status');
            $table->unsignedTinyInteger('progress_percent')->default(0)->after('progress_status');
            $table->timestamp('initiated_at')->nullable()->after('progress_percent');
            $table->timestamp('progress_updated_at')->nullable()->after('initiated_at');
            $table->index('progress_status');
        });

        Schema::create('task_progress_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('percent');
            $table->string('status', 20);
            $table->text('remarks')->nullable();
            $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['task_id', 'created_at']);
        });

        DB::table('tasks')->whereIn('status', ['submitted', 'verified'])->update([
            'progress_status' => 'completed',
            'progress_percent' => 100,
            'progress_updated_at' => DB::raw('completed_at'),
        ]);

        $manage = Permission::firstOrCreate(['name' => 'tasks.progress_manage', 'guard_name' => 'web']);
        $taskManage = Permission::where('name', 'tasks.manage')->where('guard_name', 'web')->first();
        foreach ($taskManage?->roles()->get() ?? [] as $role) {
            $role->givePermissionTo($manage);
        }
        foreach ($taskManage?->users()->get() ?? [] as $user) {
            $user->givePermissionTo($manage);
        }
        Role::where('name', 'Admin')->where('guard_name', 'web')->first()?->givePermissionTo($manage);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('task_progress_updates');

        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex(['progress_status']);
            $table->dropColumn(['progress_status', 'progress_percent', 'initiated_at', 'progress_updated_at']);
        });

        Permission::where('name', 'tasks.progress_manage')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
