<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A worker can split a day between work orders (e.g. Half Day on one
     * WO + Half Day on another), so attendance becomes one row per worker
     * per date per work order instead of one row per worker per date. The
     * "no more than one full day in total" rule is enforced in
     * Attendance::assertFitsInDay(). The new index is added before the old
     * one is dropped because MySQL needs an index starting with
     * employee_id for its foreign key at all times.
     */
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->unique(['employee_id', 'date', 'work_order_id'], 'attendances_employee_date_wo_unique');
        });

        Schema::table('attendances', function (Blueprint $table) {
            $table->dropUnique(['employee_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->unique(['employee_id', 'date']);
        });

        Schema::table('attendances', function (Blueprint $table) {
            $table->dropUnique('attendances_employee_date_wo_unique');
        });
    }
};
