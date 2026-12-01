<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * "Hire" used to only ever create a Worker Employee record. These let
     * a candidate be hired as an ERP User instead (with their own login),
     * or have an existing ERP user linked back to them afterwards,
     * without losing track of which candidate/interview a given account
     * came from.
     */
    public function up(): void
    {
        Schema::table('candidates', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('employee_id')->constrained('users')->nullOnDelete();
            $table->string('hire_type')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('candidates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn('hire_type');
        });
    }
};
