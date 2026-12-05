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
        Schema::table('internal_approval_requests', function (Blueprint $table) {
            $table->unsignedSmallInteger('submission_round')->default(1)->after('status');
        });

        Schema::create('internal_approval_request_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('internal_approval_request_id')->constrained('internal_approval_requests', 'id', 'iar_histories_request_fk')->cascadeOnDelete();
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
