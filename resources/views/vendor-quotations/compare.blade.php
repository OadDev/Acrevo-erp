@php use App\Models\VendorQuotation as VQ; @endphp
<x-app-layout>
    <x-slot name="header">
        <x-page-header title="Compare Quotations" subtitle="Material rates, labour charges and service costs side by side - lowest rate (incl. GST) first.">
            <x-slot name="actions">
                <a href="{{ route('vendor-quotations.index', array_filter(['category' => $category])) }}" class="rounded-lg border border-gray-200 px-4 py-2 text-sm font-semibold text-gray-600 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300">Back to Quotations</a>
            </x-slot>
        </x-page-header>
    </x-slot>

    @if ($sideBySide->isNotEmpty())
        <x-card :padded="false" class="mb-6">
            <div class="p-4"><h3 class="text-sm font-semibold text-gray-500">Selected Quotations ({{ $sideBySide->count() }})</h3></div>
            <div class="overflow-x-auto border-t border-gray-100 dark:border-gray-800">
                <table class="min-w-full text-sm" data-side-by-side>
                    @php
                        $cheapest = $sideBySide->first();
                        $rows = [
                            'Category' => fn ($q) => VQ::CATEGORY_SHORT[$q->category],
                            'Item / Work' => fn ($q) => $q->item_name,
                            'Type' => fn ($q) => $q->trade ?: '—',
                            'City' => fn ($q) => $q->city ?: '—',
                            'Rate' => fn ($q) => '₹'.number_format($q->rate, 2).' '.$q->unitLabel(),
                            'GST' => fn ($q) => $q->gst_percent ? rtrim(rtrim(number_format($q->gst_percent, 2), '0'), '.').'%' : '—',
                            'Rate incl. GST' => fn ($q) => '₹'.number_format($q->rateWithGst(), 2),
                            'Quantity' => fn ($q) => $q->quantity ? rtrim(rtrim(number_format($q->quantity, 2), '0'), '.') : '—',
                            'Total' => fn ($q) => '₹'.number_format($q->total_amount, 2),
                            'Brand / Team' => fn ($q) => $q->brand ?: ($q->team_size ? $q->team_size.' workers' : '—'),
                            'Inclusions' => fn ($q) => $q->inclusions ?: '—',
                            'Terms' => fn ($q) => $q->terms ?: '—',
                            'Quotation Date' => fn ($q) => $q->quotation_date?->format('d M Y') ?? '—',
                            'Valid Until' => fn ($q) => $q->valid_until ? $q->valid_until->format('d M Y').($q->isExpired() ? ' (expired)' : '') : '—',
                            'Source' => fn ($q) => VQ::SOURCES[$q->source] ?? '—',
                            'Status' => fn ($q) => VQ::STATUSES[$q->status] ?? $q->status,
                        ];
                    @endphp
                    <thead>
                        <tr class="bg-gray-50 text-left dark:bg-gray-800/50">
                            <th class="px-4 py-3 text-xs uppercase text-gray-400"></th>
                            @foreach ($sideBySide as $q)
                                <th class="px-4 py-3 align-top">
                                    <a href="{{ route('vendor-quotations.show', $q) }}" class="font-semibold text-indigo-600 hover:underline">{{ $q->vendor_name }}</a>
                                    <div class="text-xs font-normal text-gray-400">{{ $q->quotation_no }}</div>
                                    @if ($q->id === $cheapest->id && $sideBySide->count() > 1)<span class="mt-1 inline-block rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300">Lowest rate</span>@endif
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($rows as $label => $value)
                            <tr>
                                <td class="whitespace-nowrap px-4 py-2 text-xs font-medium text-gray-400">{{ $label }}</td>
                                @foreach ($sideBySide as $q)
                                    <td class="px-4 py-2 {{ $label === 'Rate incl. GST' && $q->id === $cheapest->id ? 'font-semibold text-emerald-600' : '' }}">{{ $value($q) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($sideBySide->pluck('rate_unit')->unique()->count() > 1)
                <p class="border-t border-gray-100 px-4 py-2 text-xs text-amber-600 dark:border-gray-800">These quotations use different rate bases - compare the totals or convert to the same unit before deciding.</p>
            @endif
        </x-card>
    @endif

    <x-card class="mb-4">
        <form method="GET" class="grid grid-cols-2 gap-2 sm:grid-cols-6">
            <x-select-input name="category" class="text-sm">
                <option value="">All Categories</option>
                @foreach ($categories as $cat)<option value="{{ $cat }}" @selected($category === $cat)>{{ VQ::CATEGORIES[$cat] }}</option>@endforeach
            </x-select-input>
            <x-text-input name="q" value="{{ request('q') }}" placeholder="Item / type, e.g. Cement" class="col-span-2 text-sm" />
            <x-select-input name="city" class="text-sm">
                <option value="">All Cities</option>
                @foreach ($cities as $city)<option value="{{ $city }}" @selected(request('city') === $city)>{{ $city }}</option>@endforeach
            </x-select-input>
            <x-select-input name="validity" class="text-sm">
                <option value="">Any Validity</option>
                <option value="valid" @selected(request('validity') === 'valid')>Still Valid</option>
                <option value="expired" @selected(request('validity') === 'expired')>Expired</option>
            </x-select-input>
            <x-primary-button class="justify-center">Compare</x-primary-button>
        </form>
    </x-card>

    @forelse ($groups as $group)
        <x-card :padded="false" class="mb-4" data-compare-group>
            <div class="flex flex-wrap items-center justify-between gap-2 p-4">
                <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200">{{ VQ::CATEGORY_SHORT[$group->category] }} · {{ $group->label }} <span class="font-normal text-gray-400">({{ $group->unit }})</span></h3>
                <p class="text-xs text-gray-500">{{ $group->items->count() }} quote(s) · Lowest ₹{{ number_format($group->min, 2) }} · Average ₹{{ number_format($group->avg, 2) }} · Highest ₹{{ number_format($group->max, 2) }} <span class="text-gray-400">(incl. GST)</span></p>
            </div>
            <div class="overflow-x-auto border-t border-gray-100 dark:border-gray-800">
                <table class="min-w-full text-sm">
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($group->items as $i => $q)
                            <tr class="{{ $i === 0 && $group->items->count() > 1 ? 'bg-emerald-50/60 dark:bg-emerald-500/10' : '' }}">
                                <td class="w-8 px-4 py-2 text-xs text-gray-400">{{ $i + 1 }}</td>
                                <td class="px-4 py-2"><a href="{{ route('vendor-quotations.show', $q) }}" class="font-medium text-indigo-600 hover:underline">{{ $q->vendor_name }}</a><div class="text-xs text-gray-400">{{ $q->item_name }}{{ $q->brand ? ' · '.$q->brand : '' }}</div></td>
                                <td class="px-4 py-2 text-xs text-gray-500">{{ $q->city ?: '—' }}</td>
                                <td class="whitespace-nowrap px-4 py-2 text-right">₹{{ number_format($q->rate, 2) }}</td>
                                <td class="whitespace-nowrap px-4 py-2 text-right font-medium {{ $i === 0 && $group->items->count() > 1 ? 'text-emerald-600' : '' }}">₹{{ number_format($q->rateWithGst(), 2) }}</td>
                                <td class="whitespace-nowrap px-4 py-2 text-right text-xs text-gray-500">{{ $group->min > 0 && $i > 0 ? '+'.number_format(($q->rateWithGst() - $group->min) / $group->min * 100, 1).'%' : ($i === 0 && $group->items->count() > 1 ? 'Lowest' : '') }}</td>
                                <td class="whitespace-nowrap px-4 py-2 text-xs {{ $q->isExpired() ? 'text-rose-600' : 'text-gray-400' }}">{{ $q->valid_until ? ($q->isExpired() ? 'Expired' : 'Valid till '.$q->valid_until->format('d M Y')) : '' }}</td>
                                <td class="px-4 py-2 text-xs text-gray-400">{{ VQ::SOURCES[$q->source] ?? '' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>
    @empty
        <x-card><x-empty-state icon="package" title="Nothing to compare" description="No quotations match these filters." /></x-card>
    @endforelse
</x-app-layout>
