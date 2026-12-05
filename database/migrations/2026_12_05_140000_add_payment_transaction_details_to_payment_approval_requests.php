<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * "Mark as Paid" now records how the money actually went out, for
     * later verification and audit: Transaction ID / UTR, payment date,
     * payment mode, bank / reference details and remarks. Payment proof
     * files go in the request's 'payment_proof' media collection.
     */
    public function up(): void
    {
        Schema::table('payment_approval_requests', function (Blueprint $table) {
            $table->string('transaction_ref', 100)->nullable()->after('paid_at');
            $table->date('payment_date')->nullable()->after('transaction_ref');
            $table->string('payment_mode', 40)->nullable()->after('payment_date');
            $table->string('bank_reference')->nullable()->after('payment_mode');
            $table->text('payment_remarks')->nullable()->after('bank_reference');
        });
    }

    public function down(): void
    {
        Schema::table('payment_approval_requests', function (Blueprint $table) {
            $table->dropColumn(['transaction_ref', 'payment_date', 'payment_mode', 'bank_reference', 'payment_remarks']);
        });
    }
};
