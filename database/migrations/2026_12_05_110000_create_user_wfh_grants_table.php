<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * User-wise WFH: Admin enables WFH for one person for a fixed number
     * of days (start_date..end_date, both inclusive, IST calendar days),
     * without turning it on for their whole role. Rows are never deleted -
     * revoking early just stamps revoked_at - so the WFH history of each
     * user stays on record.
     */
    public function up(): void
    {
        Schema::create('user_wfh_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedSmallInteger('days');
            $table->string('remarks', 500)->nullable();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'start_date', 'end_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_wfh_grants');
    }
};
