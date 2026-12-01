<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_approval_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('request_no')->unique();
            // Both nullable, and independently settable - a company expense
            // with no Site/Work Order at all leaves both null; a
            // Work-Order-wise request sets work_order_id (and site_id is
            // auto-filled from that work order's own site, so "per Site ID"
            // history still picks it up); a Site-ID-wise request (general
            // site overhead, not tied to one specific work order) sets only
            // site_id.
            $table->foreignUuid('site_id')->nullable()->constrained('sites')->nullOnDelete();
            $table->foreignUuid('work_order_id')->nullable()->constrained('work_orders')->nullOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('purpose');
            $table->string('category')->nullable();
            $table->string('beneficiary')->nullable();
            $table->text('remarks')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('status', ['pending', 'approved', 'rejected', 'clarification_requested', 'paid'])->default('pending');
            $table->text('response_note')->nullable();
            $table->foreignId('responded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('responded_at')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_approval_requests');
    }
};
