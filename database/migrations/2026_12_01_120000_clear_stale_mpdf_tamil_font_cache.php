<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    /**
     * mPDF caches a compiled font's metrics as storage/app/mpdf/{family}
     * {style}.mtx.json, keyed only by family+style - never by the font
     * file's own content or mtime. Any PDF rendered before this fix would
     * have cached stale metrics for the broken FreeSerif Bold under
     * "freeserifB.mtx.json" (etc), which would otherwise keep being
     * served after deploy instead of the new Noto Sans Tamil files
     * registered under that same family name in PdfDocument.
     */
    public function up(): void
    {
        File::deleteDirectory(storage_path('app/mpdf'));
    }

    public function down(): void
    {
        // Nothing to restore - it's pure cache, regenerated on next PDF render.
    }
};
