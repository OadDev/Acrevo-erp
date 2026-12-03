<?php

namespace App\Support;

use Illuminate\Http\Response;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use Symfony\Component\HttpFoundation\HeaderUtils;

class PdfDocument
{
    private Mpdf $mpdf;

    public function __construct(string $html)
    {
        // mPDF's HTML parser leans on PCRE, and the default 1MB
        // pcre.backtrack_limit is easy to exceed once a work order has
        // enough entries across enough sections (the full multi-section
        // export, e.g. inside the ZIP download) - past that, WriteHTML()
        // throws instead of rendering. Raise it well above anything this
        // app's PDFs realistically produce.
        ini_set('pcre.backtrack_limit', '10000000');
        ini_set('pcre.recursion_limit', '10000000');

        $fontDirs = (new ConfigVariables())->getDefaults()['fontDir'];
        $fontData = (new FontVariables())->getDefaults()['fontdata'];

        // mPDF auto-switches to a Unicode font when it detects Tamil text
        // (autoLangToFont below), but its built-in mapping for Tamil is
        // hardcoded to "freeserif" - a generic multi-script font whose
        // Tamil coverage is incomplete, especially bold, where missing
        // glyphs render as boxes. That mapping itself isn't configurable,
        // so the fix is to point "freeserif" at a font that actually
        // covers Tamil properly instead: Noto Sans Tamil, Regular and
        // Bold (Tamil has no italic tradition, so italic styles fall back
        // to the same files mPDF would otherwise fake-slant). This
        // replaces every PDF's Tamil rendering in one place, since all of
        // them build their PDFDocument through this same class.
        $fontDirs[] = resource_path('fonts/notosanstamil');
        $fontData['freeserif'] = [
            // These files have had the GSUB/GPOS "UseMarkFilteringSet"
            // lookup flag stripped (see resources/fonts/notosanstamil/
            // README.md) - mPDF's OTL engine throws on that flag
            // unconditionally ("MarkGlyphSets - Not tested yet"), which
            // the unmodified Google Fonts release of Noto Sans Tamil
            // triggers on both weights.
            'R' => 'NotoSansTamil-Regular.ttf',
            'B' => 'NotoSansTamil-Bold.ttf',
            'I' => 'NotoSansTamil-Regular.ttf',
            'BI' => 'NotoSansTamil-Bold.ttf',
            'useOTL' => 0xFF,
        ];

        $this->mpdf = new Mpdf([
            'format' => 'A4',
            'default_font' => 'dejavusans',
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'fontDir' => $fontDirs,
            'fontdata' => $fontData,
            'tempDir' => storage_path('app/mpdf'),
        ]);

        $this->mpdf->WriteHTML($html);
    }

    public function output(): string
    {
        return $this->mpdf->Output('', Destination::STRING_RETURN);
    }

    public function download(string $filename = 'document.pdf'): Response
    {
        // Filenames built from a person's name (payslips, attendance PDFs)
        // can legitimately contain "/" - Indian formal names commonly
        // include "S/o", "D/o", "W/o" - but Symfony's Content-Disposition
        // builder rejects "/" and "\" outright with an uncaught
        // InvalidArgumentException, 500ing the whole download.
        $filename = str_replace(['/', '\\'], '-', $filename);

        $output = $this->output();

        return new Response($output, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $filename, $this->fallbackName($filename)),
            'Content-Length' => strlen($output),
            // Every download is generated fresh from the current DB state
            // (e.g. a just-deleted attachment must never come back on the
            // next download) - never let a browser or intermediate proxy
            // cache and replay a stale copy.
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    private function fallbackName(string $filename): string
    {
        $filename = str_replace('%', '', $filename);

        return preg_replace('/[^\x20-\x7e]/', '', $filename) ?: 'document.pdf';
    }
}
