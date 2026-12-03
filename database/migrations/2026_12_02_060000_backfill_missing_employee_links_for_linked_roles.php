<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

return new class extends Migration
{
    /**
     * @see \App\Console\Commands\BackfillEmployeeLinks
     */
    public function up(): void
    {
        Artisan::call('users:backfill-employee-links');
    }

    public function down(): void
    {
        // Intentionally irreversible - this only fills in records that
        // should have existed all along; removing them on rollback would
        // just reintroduce the bug it fixes.
    }
};
