@php use App\Models\VendorQuotation as VQ; @endphp
<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="$quotation->quotation_no.' - '.$quotation->vendor_name" :subtitle="VQ::CATEGORIES[$quotation->category].' · '.$quotation->item_name">
            <x-slot name="actions">
                <x-badge :color="$quotation->status === 'selected' ? 'emerald' : ($quotation->status === 'rejected' ? 'rose' : ($quotation->status === 'shortlisted' ? 'blue' : 'gray'))">{{ VQ::STATUSES[$quotation->status] ?? $quotation->status }}</x-badge>
                @can('vendor_quotations.edit')
                    <a href="{{ route('vendor-quotations.edit', $quotation) }}" class="rounded-lg border border-gray-200 px-4 py-2 text-sm font-semibold text-gray-600 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300">Edit</a>
                @endcan
                @can('vendor_quotations.delete')
                    <form method="POST" action="{{ route('vendor-quotations.destroy', $quotation) }}" onsubmit="return confirm('Remove this quotation?')">
                        @csrf
                        @method('DELETE')
                        <button class="rounded-lg border border-rose-200 px-4 py-2 text-sm font-semibold text-rose-600 hover:bg-rose-50 dark:border-rose-500/30">Remove</button>
                    </form>
                @endcan
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-card>
                <dl class="grid grid-cols-2 gap-4 text-sm sm:grid-cols-3">
                    <div><dt class="text-gray-400">Contact</dt><dd>{{ $quotation->contact_person ?: '—' }}</dd></div>
                    <div><dt class="text-gray-400">Phone</dt><dd>{{ $quotation->phone ?: '—' }}</dd></div>
                    <div><dt class="text-gray-400">Email</dt><dd>{{ $quotation->email ?: '—' }}</dd></div>
                    <div><dt class="text-gray-400">City</dt><dd>{{ $quotation->city ?: '—' }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-gray-400">Location</dt><dd>{{ $quotation->location ?: '—' }}</dd></div>
                    <div><dt class="text-gray-400">GSTIN</dt><dd>{{ $quotation->gst_number ?: '—' }}</dd></div>
                    <div><dt class="text-gray-400">Type</dt><dd>{{ $quotation->trade ?: '—' }}</dd></div>
                    @if ($quotation->brand)<div><dt class="text-gray-400">Brand</dt><dd>{{ $quotation->brand }}</dd></div>@endif
                    @if ($quotation->team_size)<div><dt class="text-gray-400">Team Size</dt><dd>{{ $quotation->team_size }} workers</dd></div>@endif
                    <div class="col-span-2 sm:col-span-3"><dt class="text-gray-400">Description</dt><dd class="whitespace-pre-line">{{ $quotation->description ?: '—' }}</dd></div>
                    <div class="col-span-2 sm:col-span-3"><dt class="text-gray-400">Inclusions</dt><dd>{{ $quotation->inclusions ?: '—' }}</dd></div>
                    <div class="col-span-2 sm:col-span-3"><dt class="text-gray-400">Terms</dt><dd>{{ $quotation->terms ?: '—' }}</dd></div>
                    @if ($quotation->remarks)<div class="col-span-2 sm:col-span-3"><dt class="text-gray-400">Remarks</dt><dd class="whitespace-pre-line">{{ $quotation->remarks }}</dd></div>@endif
                </dl>
            </x-card>

            <x-card :padded="false">
                <div class="p-4"><h3 class="text-sm font-semibold text-gray-500">Compare with other {{ strtolower(VQ::CATEGORY_SHORT[$quotation->category]) }} quotations{{ $quotation->trade ? ' for '.$quotation->trade : '' }}</h3></div>
                @if ($similar->isEmpty())
                    <p class="border-t border-gray-100 p-4 text-sm text-gray-400 dark:border-gray-800">No other quotations for this yet.</p>
                @else
                    <table class="min-w-full divide-y divide-gray-100 border-t border-gray-100 text-sm dark:divide-gray-800 dark:border-gray-800">
                        @foreach ($similar->prepend($quotation)->sortBy(fn ($q) => $q->rateWithGst()) as $q)
                            <tr class="{{ $q->id === $quotation->id ? 'bg-indigo-50/60 dark:bg-indigo-500/10' : '' }}">
                                <td class="px-4 py-2"><a href="{{ route('vendor-quotations.show', $q) }}" class="font-medium text-indigo-600 hover:underline">{{ $q->vendor_name }}</a><div class="text-xs text-gray-400">{{ $q->item_name }} · {{ $q->city }}</div></td>
                                <td class="px-4 py-2 text-right">₹{{ number_format($q->rate, 2) }} <span class="text-xs text-gray-400">{{ $q->unitLabel() }}</span></td>
                                <td class="px-4 py-2 text-right text-xs text-gray-500">₹{{ number_format($q->rateWithGst(), 2) }} incl. GST</td>
                                <td class="px-4 py-2 text-xs {{ $q->isExpired() ? 'text-rose-600' : 'text-gray-400' }}">{{ $q->valid_until ? ($q->isExpired() ? 'Expired' : 'Valid till '.$q->valid_until->format('d M Y')) : '' }}</td>
                            </tr>
                        @endforeach
                    </table>
                    <div class="border-t border-gray-100 p-3 text-right dark:border-gray-800">
                        <a href="{{ route('vendor-quotations.compare', ['ids' => $similar->pluck('id')->all()]) }}" class="text-xs font-medium text-indigo-600 hover:underline">Open full comparison →</a>
                    </div>
                @endif
            </x-card>
        </div>

        <div class="space-y-6">
            <x-card>
                <h3 class="mb-3 text-sm font-semibold text-gray-500">Rate</h3>
                <p class="text-2xl font-semibold text-gray-900 dark:text-white">₹{{ number_format($quotation->rate, 2) }} <span class="text-sm font-normal text-gray-400">{{ $quotation->unitLabel() }}</span></p>
                <dl class="mt-3 space-y-1 text-sm">
                    @if ($quotation->quantity)<div class="flex justify-between"><dt class="text-gray-400">Quantity</dt><dd>{{ rtrim(rtrim(number_format($quotation->quantity, 2), '0'), '.') }}</dd></div>@endif
                    <div class="flex justify-between"><dt class="text-gray-400">Subtotal</dt><dd>₹{{ number_format($quotation->subtotal, 2) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-gray-400">GST {{ $quotation->gst_percent ? '('.rtrim(rtrim(number_format($quotation->gst_percent, 2), '0'), '.').'%)' : '' }}</dt><dd>₹{{ number_format($quotation->gst_amount, 2) }}</dd></div>
                    <div class="flex justify-between border-t border-gray-100 pt-1 font-semibold dark:border-gray-800"><dt>Total</dt><dd>₹{{ number_format($quotation->total_amount, 2) }}</dd></div>
                </dl>
                <dl class="mt-4 space-y-1 border-t border-gray-100 pt-3 text-sm dark:border-gray-800">
                    <div class="flex justify-between"><dt class="text-gray-400">Quotation Date</dt><dd>{{ $quotation->quotation_date?->format('d M Y') ?? '—' }}</dd></div>
                    <div class="flex justify-between"><dt class="text-gray-400">Valid Until</dt><dd class="{{ $quotation->isExpired() ? 'font-medium text-rose-600' : '' }}">{{ $quotation->valid_until?->format('d M Y') ?? '—' }}{{ $quotation->isExpired() ? ' (expired)' : '' }}</dd></div>
                    <div class="flex justify-between"><dt class="text-gray-400">Source</dt><dd>{{ VQ::SOURCES[$quotation->source] ?? '—' }}</dd></div>
                    @if ($quotation->source_detail)<div class="text-right text-xs text-gray-500">{{ $quotation->source_detail }}</div>@endif
                    <div class="flex justify-between"><dt class="text-gray-400">Added by</dt><dd>{{ $quotation->creator?->name ?? '—' }}</dd></div>
                </dl>
            </x-card>

            <x-card>
                <h3 class="mb-3 text-sm font-semibold text-gray-500">Documents ({{ $quotation->getMedia('documents')->count() }})</h3>
                <ul class="space-y-2 text-sm">
                    @forelse ($quotation->getMedia('documents') as $doc)
                        <li class="flex items-center gap-2">
                            <x-icon name="file-text" class="h-4 w-4 shrink-0 text-gray-400" />
                            <a href="{{ $doc->getUrl() }}" target="_blank" class="min-w-0 flex-1 truncate text-indigo-600 hover:underline">{{ $doc->file_name }}</a>
                            @can('vendor_quotations.edit')
                                <form method="POST" action="{{ route('vendor-quotations.documents.destroy', [$quotation, $doc]) }}" onsubmit="return confirm('Remove this document?')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="text-xs text-rose-600 hover:underline">Remove</button>
                                </form>
                            @endcan
                        </li>
                    @empty
                        <li class="text-gray-400">No documents uploaded.</li>
                    @endforelse
                </ul>
                @can('vendor_quotations.edit')
                    <form method="POST" action="{{ route('vendor-quotations.documents.store', $quotation) }}" enctype="multipart/form-data" class="mt-3 space-y-2 border-t border-gray-100 pt-3 dark:border-gray-800">
                        @csrf
                        <input type="file" name="documents[]" multiple required accept=".{{ str_replace(',', ',.', VQ::DOCUMENT_MIMES) }}" class="block w-full text-xs">
                        <button class="rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">Upload</button>
                    </form>
                @endcan
            </x-card>
        </div>
    </div>
</x-app-layout>
