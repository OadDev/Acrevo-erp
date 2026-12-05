<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * "Clear Chat" never deletes anything. Each clear writes one
     * chat_clears row (who, when, which thread, how many messages) and
     * stamps every message that was visible at that moment with
     * cleared_at + chat_clear_id. The Clearable global scope then hides
     * those rows from every normal screen, poll, unread count, PDF and
     * search, while the rows and their attachments stay in the database
     * for Admin audit (Administration > Cleared Chats) and recovery
     * (restoring a clear just nulls the two columns back out).
     */
    private array $messageTables = ['messages', 'ticket_comments', 'approval_request_comments'];

    public function up(): void
    {
        Schema::create('chat_clears', function (Blueprint $table) {
            $table->id();
            $table->string('chat_type', 60)->index();
            $table->string('thread_type');
            $table->string('thread_id', 36);
            $table->foreignId('cleared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('message_count')->default(0);
            $table->timestamp('restored_at')->nullable();
            $table->foreignId('restored_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['thread_type', 'thread_id']);
        });

        foreach ($this->messageTables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->timestamp('cleared_at')->nullable()->index();
                $table->foreignId('chat_clear_id')->nullable()->constrained('chat_clears')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach ($this->messageTables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropConstrainedForeignId('chat_clear_id');
                $table->dropIndex(['cleared_at']);
                $table->dropColumn('cleared_at');
            });
        }

        Schema::dropIfExists('chat_clears');
    }
};
