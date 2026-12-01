<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Full login/logout session audit - who, what role they held at the
     * time, when they logged in/out, how long the session lasted, IP,
     * device/browser, and whether it ended by an explicit logout or was
     * left to go stale (never logged out, past the session's own
     * lifetime - tracked as "active" here and shown as interrupted/
     * auto-expired once that lifetime has passed, computed on read so
     * this doesn't depend on a scheduled job being configured).
     *
     * user_name/user_email/role_name are snapshotted at login time -
     * both because a user's role can change afterwards (the audit
     * should reflect what it was then) and so the row stays meaningful
     * even if the user is later deleted.
     */
    public function up(): void
    {
        Schema::create('login_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_name');
            $table->string('user_email')->nullable();
            $table->string('role_name')->nullable();
            $table->timestamp('login_at');
            $table->timestamp('logout_at')->nullable();
            $table->string('ip_address')->nullable();
            $table->string('user_agent')->nullable();
            $table->string('device')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();

            $table->index(['user_id', 'login_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_activities');
    }
};
