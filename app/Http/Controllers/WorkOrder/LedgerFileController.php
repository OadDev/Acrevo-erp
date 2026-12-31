<?php

namespace App\Http\Controllers\WorkOrder;

use App\Http\Controllers\Controller;
use App\Models\WorkOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileIsTooBig;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Old ledger records (Google Sheets exports, scanned books, supporting
 * documents) attached to a WO's Site Ledger or Company Ledger, kept in
 * their original format for reference. {ledgerType} is "site" or
 * "company"; each has its own permissions:
 *   view / download  -> wo_ledger.view           | company_ledger.view
 *   upload           -> wo_ledger.files_upload   | company_ledger.files_upload
 *   remove           -> wo_ledger.files_remove   | company_ledger.files_remove
 *   replace          -> upload + remove
 */
class LedgerFileController extends Controller
{
    public const MIMES = 'xlsx,xls,xlsm,csv,ods,pdf,doc,docx,txt,jpg,jpeg,png,webp,zip';

    public const MAX_KB = 51200;

    public const MAX_FILES = 20;

    private const TYPES = [
        'site' => ['prefix' => 'wo_ledger', 'collection' => WorkOrder::SITE_LEDGER_FILES, 'label' => 'Site Ledger'],
        'company' => ['prefix' => 'company_ledger', 'collection' => WorkOrder::COMPANY_LEDGER_FILES, 'label' => 'Company Ledger'],
    ];

    public function store(Request $request, WorkOrder $workOrder, string $ledgerType): RedirectResponse
    {
        $type = $this->type($ledgerType, 'files_upload');

        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:'.self::MAX_FILES],
            'files.*' => ['file', 'max:'.self::MAX_KB, 'mimes:'.self::MIMES],
            'note' => ['nullable', 'string', 'max:500'],
        ], $this->messages());

        try {
            DB::transaction(function () use ($request, $workOrder, $type) {
                foreach ($request->file('files') as $file) {
                    $workOrder->addMedia($file)
                        ->withCustomProperties(array_filter([
                            'note' => $request->input('note'),
                            'uploaded_by' => $request->user()->id,
                            'uploaded_by_name' => $request->user()->name,
                        ]))
                        ->toMediaCollection($type['collection']);
                }
            });
        } catch (FileIsTooBig) {
            return back()->withErrors(['files' => 'A file is too large (max 50 MB each).']);
        }

        $count = count($request->file('files'));

        return $this->backToTab($ledgerType, "{$count} file".($count === 1 ? '' : 's')." attached to the {$type['label']}.");
    }

    public function download(WorkOrder $workOrder, string $ledgerType, Media $media)
    {
        $type = $this->type($ledgerType, 'view');
        $this->ensureBelongs($workOrder, $media, $type);

        return response()->download($media->getPath(), $media->file_name);
    }

    public function replace(Request $request, WorkOrder $workOrder, string $ledgerType, Media $media): RedirectResponse
    {
        $type = $this->type($ledgerType, 'files_upload');
        $this->type($ledgerType, 'files_remove');
        $this->ensureBelongs($workOrder, $media, $type);

        $request->validate([
            'file' => ['required', 'file', 'max:'.self::MAX_KB, 'mimes:'.self::MIMES],
        ], $this->messages());

        try {
            DB::transaction(function () use ($request, $workOrder, $type, $media) {
                $workOrder->addMediaFromRequest('file')
                    ->withCustomProperties(array_filter([
                        'note' => $media->getCustomProperty('note'),
                        'uploaded_by' => $request->user()->id,
                        'uploaded_by_name' => $request->user()->name,
                        'replaced' => $media->file_name,
                    ]))
                    ->toMediaCollection($type['collection']);
                $media->delete();
            });
        } catch (FileIsTooBig) {
            return back()->withErrors(['file' => 'That file is too large (max 50 MB).']);
        }

        return $this->backToTab($ledgerType, "{$media->file_name} replaced.");
    }

    public function destroy(WorkOrder $workOrder, string $ledgerType, Media $media): RedirectResponse
    {
        $type = $this->type($ledgerType, 'files_remove');
        $this->ensureBelongs($workOrder, $media, $type);

        $media->delete();

        return $this->backToTab($ledgerType, "{$media->file_name} removed from the {$type['label']}.");
    }

    /** @return array{prefix: string, collection: string, label: string} */
    private function type(string $ledgerType, string $action): array
    {
        $type = self::TYPES[$ledgerType] ?? abort(404);
        abort_unless(auth()->user()?->can("{$type['prefix']}.{$action}"), 403, "You do not have permission for this {$type['label']} file action.");

        return $type;
    }

    private function ensureBelongs(WorkOrder $workOrder, Media $media, array $type): void
    {
        abort_unless(
            $media->model_type === $workOrder->getMorphClass()
            && (string) $media->model_id === (string) $workOrder->getKey()
            && $media->collection_name === $type['collection'],
            404
        );
    }

    private function backToTab(string $ledgerType, string $message): RedirectResponse
    {
        return back()->with('success', $message);
    }

    private function messages(): array
    {
        return [
            'files.*.mimes' => 'Ledger files must be Excel, CSV, PDF, Word, text, image or ZIP files.',
            'files.*.max' => 'Each ledger file can be up to 50 MB.',
            'files.max' => 'You can attach up to '.self::MAX_FILES.' files at a time.',
            'file.mimes' => 'Ledger files must be Excel, CSV, PDF, Word, text, image or ZIP files.',
            'file.max' => 'Each ledger file can be up to 50 MB.',
        ];
    }
}
