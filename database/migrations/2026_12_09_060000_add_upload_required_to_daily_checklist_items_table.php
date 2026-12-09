<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every checklist item effectively required a proof photo/video
     * before it could be marked done - this makes that configurable per
     * item instead of hardcoded. Defaults to true (Compulsory Upload) so
     * every existing item keeps behaving exactly as it always did unless
     * someone deliberately marks it Optional.
     */
    public function up(): void
    {
        Schema::table('daily_checklist_items', function (Blueprint $table) {
            $table->boolean('upload_required')->default(true)->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('daily_checklist_items', function (Blueprint $table) {
            $table->dropColumn('upload_required');
        });
    }
};
