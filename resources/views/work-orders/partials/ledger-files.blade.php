@php
    // $ledgerType: 'site' | 'company'
    $prefix = $ledgerType === 'company' ? 'company_ledger' : 'wo_ledger';
    $label = $ledgerType === 'company' ? 'Company Ledger' : 'Site Ledger';
    $collection = $ledgerType === 'company' ? \App\Models\WorkOrder::COMPANY_LEDGER_FILES : \App\Models\WorkOrder::SITE_LEDGER_FILES;
    $files = $workOrder->getMedia($collection)->sortByDesc('created_at');
    $canUpload = auth()->user()->can("{$prefix}.files_upload");
    $canRemove = auth()->user()->can("{$prefix}.files_remove");
    $fmtSize = fn (int $bytes) => $bytes >= 1048576 ? number_format($bytes / 1048576, 1).' MB' : number_format(max($bytes, 1) / 1024, 0).' KB';
@endphp

<x-card class="mt-6" :padded="false" data-ledger-files="{{ $ledgerType }}">
    <div class="p-4">
        <h3 class="text-sm font-semibold text-gray-500">{{ $label }} Files ({{ $files->count() }})</h3>
        <p class="mt-1 text-xs text-gray-400">Attach old ledger records (Excel, CSV, PDF and supporting documents) for reference. Only the entries you need have to be typed in above - the original file can be downloaded any time. These files are also included in the full WO ZIP download.</p>
    </div>

    @if ($files->isNotEmpty())
        <ul class="divide-y divide-gray-100 border-t border-gray-100 dark:divide-gray-800 dark:border-gray-800">
            @foreach ($files as $file)
                <li class="flex flex-wrap items-center gap-3 px-4 py-3" x-data="{ replacing: false }">
                    <x-icon name="file-text" class="h-5 w-5 shrink-0 text-gray-400" />
                    <div class="min-w-0 flex-1">
                        <div class="truncate text-sm font-medium text-gray-700 dark:text-gray-200">{{ $file->file_name }}</div>
                        <div class="text-xs text-gray-400">
                            {{ strtoupper(pathinfo($file->file_name, PATHINFO_EXTENSION)) }} · {{ $fmtSize((int) $file->size) }} ·
                            {{ $file->created_at->format('d M Y, h:i A') }}
                            @if ($file->getCustomProperty('uploaded_by_name')) · by {{ $file->getCustomProperty('uploaded_by_name') }} @endif
                            @if ($file->getCustomProperty('replaced')) · replaced {{ $file->getCustomProperty('replaced') }} @endif
                        </div>
                        @if ($file->getCustomProperty('note'))
                            <div class="mt-0.5 text-xs text-gray-500">{{ $file->getCustomProperty('note') }}</div>
                        @endif
                    </div>
                    <div class="flex shrink-0 items-center gap-3 text-xs font-medium">
                        <a href="{{ $file->getUrl() }}" target="_blank" class="text-indigo-600 hover:underline">View</a>
                        <a data-download href="{{ route('work-orders.ledger-files.download', [$workOrder, $ledgerType, $file]) }}" class="text-indigo-600 hover:underline">Download</a>
                        @if ($canUpload && $canRemove)
                            <button type="button" @click="replacing = ! replacing" class="text-amber-600 hover:underline">Replace</button>
                        @endif
                        @if ($canRemove)
                            <form method="POST" action="{{ route('work-orders.ledger-files.destroy', [$workOrder, $ledgerType, $file]) }}" onsubmit="return confirm('Remove {{ addslashes($file->file_name) }}? This cannot be undone.')">
                                @csrf
                                @method('DELETE')
                                <button class="text-rose-600 hover:underline">Remove</button>
                            </form>
                        @endif
                    </div>
                    @if ($canUpload && $canRemove)
                        <form method="POST" action="{{ route('work-orders.ledger-files.replace', [$workOrder, $ledgerType, $file]) }}" enctype="multipart/form-data" x-show="replacing" x-cloak class="flex w-full flex-wrap items-center gap-2 rounded-lg bg-gray-50 p-2 dark:bg-gray-800/50">
                            @csrf
                            <input type="file" name="file" required accept=".{{ str_replace(',', ',.', \App\Http\Controllers\WorkOrder\LedgerFileController::MIMES) }}" class="text-xs">
                            <button class="rounded-lg bg-amber-600 px-3 py-1 text-xs font-semibold text-white hover:bg-amber-500">Upload Replacement</button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @if ($canUpload)
        <form method="POST" action="{{ route('work-orders.ledger-files.store', [$workOrder, $ledgerType]) }}" enctype="multipart/form-data" class="space-y-2 border-t border-gray-100 p-4 dark:border-gray-800">
            @csrf
            <input type="file" name="files[]" multiple required accept=".{{ str_replace(',', ',.', \App\Http\Controllers\WorkOrder\LedgerFileController::MIMES) }}" class="block w-full text-sm text-gray-600 file:mr-3 file:rounded-lg file:border-0 file:bg-indigo-50 file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-indigo-700 dark:text-gray-300">
            <input type="text" name="note" maxlength="500" placeholder="Note (optional) - e.g. Site expenses Jan-Jun 2026 from Google Sheets" class="block w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-800">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs text-gray-400">Excel, CSV, PDF, Word, images or ZIP · up to 50 MB each · up to {{ \App\Http\Controllers\WorkOrder\LedgerFileController::MAX_FILES }} files at a time</span>
                <button class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">Attach Files</button>
            </div>
        </form>
    @endif
</x-card>
