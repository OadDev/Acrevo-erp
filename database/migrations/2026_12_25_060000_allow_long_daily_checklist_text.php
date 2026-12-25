<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A checklist point was a 255-character column with no length check in
     * front of it, so a longer point made the database reject the whole
     * save (a 500 error). Points become TEXT (the form allows up to
     * DailyChecklistItem::DESCRIPTION_MAX characters) and the daily work
     * title grows to 500 characters (DailyChecklist::TITLE_MAX).
     */
    public function up(): void
    {
        Schema::table('daily_checklist_items', function (Blueprint $table) {
            $table->text('description')->change();
        });

        Schema::table('daily_checklists', function (Blueprint $table) {
            $table->string('title', 500)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('daily_checklist_items', function (Blueprint $table) {
            $table->string('description')->change();
        });

        Schema::table('daily_checklists', function (Blueprint $table) {
            $table->string('title')->nullable()->change();
        });
    }
};
