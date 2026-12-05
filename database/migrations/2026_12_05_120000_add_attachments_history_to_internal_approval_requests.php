<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Internal Approval Requests get supporting-document attachments (Spatie
     * media, 'attachments' collection, each file tagged with the submission
     * round it came in with) and a full approval history: every submission,
     * resubmission and decision is one row here, so the trail - and every
     * attachment from every round - survives resubmissions instead of being
     * overwritten in place.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('internal_approval_requests', 'submission_round')) {
            Schema::table('internal_approval_requests', function (Blueprint $table) {
                $table->unsignedSmallInteger('submission_round')->default(1)->after('status');
            });
        }

        // MySQL can't roll back table changes, so a run that failed after
        // creating this table (before the backfill below) leaves it behind
        // empty. Start it afresh so the migration can simply be re-run.
        Schema::dropIfExists('internal_approval_request_histories');

        // Foreign key names are unique across a whole MySQL database, and the
        // demo connection keeps its "demo_" tables in the same database as the
        // live ones - so the name carries the connection's table prefix.
        $foreignKeyName = Schema::getConnection()->getTablePrefix().'iar_histories_request_fk';

        Schema::create('internal_approval_request_histories', function (Blueprint $table) use ($foreignKeyName) {
            $table->id();
            $table->foreignUuid('internal_approval_request_id')->constrained('internal_approval_requests', 'id', $foreignKeyName)->cascadeOnDelete();
            $table->unsignedSmallInteger('round')->default(1);
            $table->string('action', 40);
            $table->string('status', 40)->nullable();
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['internal_approval_request_id', 'created_at'], 'iar_histories_request_created_idx');
        });

        // Existing requests start their history with what we know: when they
        // were submitted, and the decision on them if there was one.
        DB::table('internal_approval_requests')->orderBy('created_at')->get()->each(function ($row) {
            DB::table('internal_approval_request_histories')->insert([
                'internal_approval_request_id' => $row->id,
                'round' => 1,
                'action' => 'submitted',
                'status' => 'pending',
                'title' => $row->title,
                'description' => $row->description,
                'user_id' => $row->requested_by,
                'created_at' => $row->created_at,
                'updated_at' => $row->created_at,
            ]);

            if ($row->responded_at && in_array($row->status, ['approved', 'rejected', 'modification_requested'], true)) {
                DB::table('internal_approval_request_histories')->insert([
                    'internal_approval_request_id' => $row->id,
                    'round' => 1,
                    'action' => $row->status,
                    'status' => $row->status,
                    'note' => $row->response_note,
                    'user_id' => $row->responded_by,
                    'created_at' => $row->responded_at,
                    'updated_at' => $row->responded_at,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('internal_approval_request_histories');

        Schema::table('internal_approval_requests', function (Blueprint $table) {
            $table->dropColumn('submission_round');
        });
    }
};
