<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A free-text note on a Worker Attendance entry (WO > Worker
     * Attendance) - e.g. why a worker left early, or what they were
     * doing on a half day. Separate from work_details, which is staff
     * attendance's own field and not used by Worker Attendance at all.
     */
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->text('remarks')->nullable()->after('advance');
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropColumn('remarks');
        });
    }
};
