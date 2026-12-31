@php
    use App\Models\VendorQuotation as VQ;
    $filterKeys = ['q', 'city', 'source', 'status', 'validity', 'from', 'to'];
    $activeFilters = array_filter(request()->only($filterKeys));
@endphp
<x-app-layout>
    <x-slot name="header">
        <x-page-header title="Supplier &amp; Contractor Quotations" subtitle="Rates from material suppliers, labour contractors and service providers - in one place, ready to compare.">
            <x-slot name="actions">
                <a href="{{ route('vendor-quotations.compare', array_filter(['category' => $category]) + $activeFilters) }}" class="rounded-lg border border-gray-200 px-4 py-2 text-sm font-semibold text-gray-600 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">Compare Rates</a>
                @can('vendor_quotations.create')
                    <x-link-button :href="route('vendor-quotations.create', array_filter(['category' => $category]))">+ Add Quotation</x-link-button>
                @endcan
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <a href="{{ route('vendor-quotations.index', $activeFilters) }}" class="rounded-lg px-3 py-1.5 text-sm font-medium {{ ! $category ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300' }}">All ({{ $counts->sum() }})</a>
        @foreach ($categories as $cat)
            <a href="{{ route('vendor-quotations.index', ['category' => $cat] + $activeFilters) }}" class="rounded-lg px-3 py-1.5 text-sm font-medium {{ $category === $cat ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300' }}">{{ VQ::CATEGORIES[$cat] }} ({{ $counts[$cat] ?? 0 }})</a>
        @endforeach
    </div>

    <x-card class="mb-4">
        <form method="GET" class="grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-8">
            @if ($category)<input type="hidden" name="category" value="{{ $category }}">@endif
            <x-text-input name="q" value="{{ request('q') }}" placeholder="Search supplier, item, trade, brand" class="col-span-2 text-sm" />
            <x-select-input name="city" class="text-sm">
                <option value="">All Cities</option>
                @foreach ($cities as $city)<option value="{{ $city }}" @selected(request('city') === $city)>{{ $city }}</option>@endforeach
            </x-select-input>
            <x-select-input name="source" class="text-sm">
                <option value="">All Sources</option>
                @foreach (VQ::SOURCES as $key => $label)<option value="{{ $key }}" @selected(request('source') === $key)>{{ $label }}</option>@endforeach
            </x-select-input>
            <x-select-input name="validity" class="text-sm">
                <option value="">Any Validity</option>
                <option value="valid" @selected(request('validity') === 'valid')>Still Valid</option>
                <option value="expired" @selected(request('validity') === 'expired')>Expired</option>
            </x-select-input>
            <x-text-input type="date" name="from" value="{{ request('from') }}" class="text-sm" title="Quotation date from" />
            <x-text-input type="date" name="to" value="{{ request('to') }}" class="text-sm" title="Quotation date to" />
            <x-primary-button class="justify-center">Filter</x-primary-button>
        </form>
    </x-card>

    <form method="GET" action="{{ route('vendor-quotations.compare') }}" x-data="{ picked: [] }">
        <div class="mb-2 flex items-center justify-between text-xs text-gray-500">
            <span>Tick two or more quotations to compare them side by side.</span>
            <button type="submit" :disabled="picked.length < 2" class="rounded-lg bg-indigo-600 px-3 py-1.5 font-semibold text-white disabled:cursor-not-allowed disabled:opacity-40" x-text="`Compare Selected (${picked.length})`">Compare Selected</button>
        </div>
        <x-card :padded="false">
            @if ($quotations->isEmpty())
                <div class="p-6"><x-empty-state icon="package" title="No quotations" description="{{ $activeFilters ? 'Nothing matches these filters.' : 'Add the first supplier or contractor quotation.' }}" /></div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-100 text-sm dark:divide-gray-800">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:bg-gray-800/50 dark:text-gray-400">
                            <tr>
                                <th class="px-3 py-3"></th>
                                <th class="px-3 py-3">Quotation</th>
                                <th class="px-3 py-3">Supplier / Contractor</th>
                                <th class="px-3 py-3">Item / Work</th>
                                <th class="px-3 py-3 text-right">Rate</th>
                                <th class="px-3 py-3 text-right">Total (incl. GST)</th>
                                <th class="px-3 py-3">Date / Validity</th>
                                <th class="px-3 py-3">Source</th>
                                <th class="px-3 py-3">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($quotations as $q)
                                <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/40">
                                    <td class="px-3 py-3"><input type="checkbox" name="ids[]" value="{{ $q->id }}" x-model="picked" class="rounded border-gray-300 text-indigo-600"></td>
                                    <td class="px-3 py-3">
                                        <a href="{{ route('vendor-quotations.show', $q) }}" class="font-medium text-indigo-600 hover:underline">{{ $q->quotation_no }}</a>
                                        <div class="text-xs text-gray-400">{{ VQ::CATEGORY_SHORT[$q->category] }}{{ $q->getMedia('documents')->isNotEmpty() ? ' · '.$q->getMedia('documents')->count().' doc(s)' : '' }}</div>
                                    </td>
                                    <td class="px-3 py-3">
                                        <div class="font-medium text-gray-800 dark:text-gray-200">{{ $q->vendor_name }}</div>
                                        <div class="text-xs text-gray-400">{{ collect([$q->contact_person, $q->phone, $q->city])->filter()->join(' · ') }}</div>
                                    </td>
                                    <td class="px-3 py-3">
                                        <div class="text-gray-800 dark:text-gray-200">{{ $q->item_name }}</div>
                                        <div class="text-xs text-gray-400">{{ collect([$q->trade, $q->brand, $q->team_size ? $q->team_size.' workers' : null])->filter()->join(' · ') }}</div>
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3 text-right">₹{{ number_format($q->rate, 2) }}<div class="text-xs text-gray-400">{{ $q->unitLabel() }}</div></td>
                                    <td class="whitespace-nowrap px-3 py-3 text-right font-medium">₹{{ number_format($q->total_amount, 2) }}<div class="text-xs text-gray-400">{{ $q->gst_percent ? 'GST '.rtrim(rtrim(number_format($q->gst_percent, 2), '0'), '.').'%' : 'No GST' }}</div></td>
                                    <td class="whitespace-nowrap px-3 py-3 text-xs">
                                        {{ $q->quotation_date?->format('d M Y') ?? '—' }}
                                        <div class="{{ $q->isExpired() ? 'font-medium text-rose-600' : 'text-gray-400' }}">{{ $q->valid_until ? ($q->isExpired() ? 'Expired ' : 'Valid till ').$q->valid_until->format('d M Y') : 'No validity' }}</div>
                                    </td>
                                    <td class="px-3 py-3 text-xs text-gray-500">{{ VQ::SOURCES[$q->source] ?? '—' }}</td>
                                    <td class="px-3 py-3"><x-badge :status="$q->status === 'selected' ? 'approved' : ($q->status === 'shortlisted' ? 'in_progress' : $q->status)" >{{ VQ::STATUSES[$q->status] ?? $q->status }}</x-badge></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-card>
    </form>

    <div class="mt-4">{{ $quotations->links() }}</div>
</x-app-layout>
