@php
    $tabs = \App\Support\WorkOrderPdfSections::forUser(auth()->user());
    $canSeeCompanyLedger = array_key_exists('company-ledger', $tabs);
    $canSeeLedger = array_key_exists('ledger', $tabs);
    $validTabs = array_keys($tabs);
    $initialTab = in_array(request('tab'), $validTabs, true) ? request('tab') : 'site';
    $csvExportRoutes = ['ledger' => 'work-orders.ledger.export', 'company-ledger' => 'work-orders.company-ledger.export'];
@endphp
<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="($workOrder->site?->site_no ? $workOrder->site->site_no.' — ' : '').$workOrder->work_order_no" :subtitle="$workOrder->title">
            <x-slot name="actions">
                <x-badge :status="$workOrder->status" class="text-sm" />
                @can('assets.view')
                    <x-link-button :href="route('work-orders.equipment.index', $workOrder)" variant="secondary">Equipment</x-link-button>
                @endcan
                @can('work_orders.cancel')
                    @if (! in_array($workOrder->status, ['completed', 'cancelled']))
                        <form method="POST" action="{{ route('work-orders.cancel', $workOrder) }}" onsubmit="return confirm('Cancel this work order?')">
                            @csrf
                            <button class="rounded-lg border border-rose-200 px-4 py-2 text-sm font-semibold text-rose-600 hover:bg-rose-50 dark:border-rose-500/30 dark:hover:bg-rose-500/10">Cancel</button>
                        </form>
                    @endif
                @endcan
                @can('work_orders.edit')
                    @if ($workOrder->status === 'client_review')
                        <form method="POST" action="{{ route('work-orders.complete', $workOrder) }}" onsubmit="return confirm('Mark this work order completed on the client\'s behalf?')">
                            @csrf
                            <x-primary-button>Mark Completed</x-primary-button>
                        </form>
                    @endif
                @endcan
                @can('work_orders.edit')
                    <a href="{{ route('work-orders.edit', $workOrder) }}" class="rounded-lg border border-gray-200 px-4 py-2 text-sm font-semibold text-gray-600 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">Edit</a>
                @endcan
                @if (auth()->user()->hasRole('Admin'))
                    <form method="POST" action="{{ route('work-orders.destroy', $workOrder) }}" onsubmit="return confirm('Permanently remove this work order? This cannot be undone.')">
                        @csrf
                        @method('DELETE')
                        <button class="rounded-lg border border-rose-200 px-4 py-2 text-sm font-semibold text-rose-600 hover:bg-rose-50 dark:border-rose-500/30 dark:hover:bg-rose-500/10">Remove</button>
                    </form>
                @endif

                <x-dropdown align="right" width="64">
                    <x-slot name="trigger">
                        <button type="button" class="inline-flex items-center gap-1.5 rounded-lg border border-gray-200 px-4 py-2 text-sm font-semibold text-gray-600 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">
                            <x-icon name="download" class="h-4 w-4" /> Download PDF
                        </button>
                    </x-slot>
                    <x-slot name="content">
                        <x-dropdown-link href="{{ route('work-orders.pdf', $workOrder) }}" class="font-semibold">Full Work Order</x-dropdown-link>
                        <div class="my-1 border-t border-gray-100 dark:border-gray-700"></div>
                        @foreach ($tabs as $key => $label)
                            @if ($workOrder->hasAttachmentsForSection($key) || isset($csvExportRoutes[$key]))
                                <div class="flex items-center justify-between gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800">
                                    <a href="{{ route('work-orders.pdf.section', [$workOrder, $key]) }}" class="flex-1 truncate hover:underline">{{ $label }}</a>
                                    @if ($workOrder->hasAttachmentsForSection($key))
                                        <a href="{{ route('work-orders.zip.section', [$workOrder, $key]) }}" class="shrink-0 rounded border border-gray-300 px-1.5 py-0.5 text-xs font-semibold text-gray-500 hover:border-gray-400 hover:text-gray-800 dark:border-gray-600 dark:text-gray-400 dark:hover:text-gray-100" title="Download only this section's attachments as a ZIP">ZIP</a>
                                    @endif
                                    @if (isset($csvExportRoutes[$key]))
                                        <a href="{{ route($csvExportRoutes[$key], $workOrder) }}" class="shrink-0 rounded border border-gray-300 px-1.5 py-0.5 text-xs font-semibold text-gray-500 hover:border-gray-400 hover:text-gray-800 dark:border-gray-600 dark:text-gray-400 dark:hover:text-gray-100" title="Download this section's entries as a CSV">CSV</a>
                                    @endif
                                </div>
                            @else
                                <x-dropdown-link href="{{ route('work-orders.pdf.section', [$workOrder, $key]) }}">{{ $label }}</x-dropdown-link>
                            @endif
                        @endforeach
                        <div class="my-1 border-t border-gray-100 dark:border-gray-700"></div>
                        <x-dropdown-link href="{{ route('work-orders.zip', $workOrder) }}" class="font-semibold">ZIP — Details + All Attachments</x-dropdown-link>
                    </x-slot>
                </x-dropdown>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div x-data="{ tab: '{{ $initialTab }}' }">
        <div class="mb-6 flex gap-1 overflow-x-auto border-b border-gray-200 dark:border-gray-800">
            {{-- Discussion is in $tabs only so it can be downloaded from the
                 PDF/ZIP menu; its tab button is the fixed one after this loop. --}}
            @foreach (\Illuminate\Support\Arr::except($tabs, 'discussion') as $key => $label)
                <button
                    @click="tab = '{{ $key }}'"
                    :class="tab === '{{ $key }}' ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-700 dark:hover:text-gray-300'"
                    class="whitespace-nowrap border-b-2 px-4 py-2.5 text-sm font-medium transition"
                >{{ $label }}</button>
            @endforeach
            <button
                @click="tab = 'discussion'"
                :class="tab === 'discussion' ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-700 dark:hover:text-gray-300'"
                class="whitespace-nowrap border-b-2 px-4 py-2.5 text-sm font-medium transition"
            >Discussion</button>
        </div>

        <div x-show="tab === 'site'">
            @include('work-orders.tabs.site')
        </div>
        @if (array_key_exists('overview', $tabs))
            <div x-show="tab === 'overview'" x-cloak>
                @include('work-orders.tabs.overview')
            </div>
        @endif
        <div x-show="tab === 'team'" x-cloak>
            @include('work-orders.tabs.team')
        </div>
        @if (array_key_exists('checklist', $tabs))
            <div x-show="tab === 'checklist'" x-cloak>
                @include('work-orders.tabs.checklist')
            </div>
        @endif
        @if (array_key_exists('progress', $tabs))
            <div x-show="tab === 'progress'" x-cloak>
                @include('work-orders.tabs.progress')
            </div>
        @endif
        @if (array_key_exists('materials', $tabs))
            <div x-show="tab === 'materials'" x-cloak>
                @include('work-orders.tabs.materials')
            </div>
        @endif
        @if (array_key_exists('manpower', $tabs))
            <div x-show="tab === 'manpower'" x-cloak>
                @include('work-orders.tabs.manpower')
            </div>
        @endif
        @if (array_key_exists('mb', $tabs))
            <div x-show="tab === 'mb'" x-cloak>
                @include('work-orders.tabs.measurement-book')
            </div>
        @endif
        @if (array_key_exists('attendance', $tabs))
            <div x-show="tab === 'attendance'" x-cloak>
                @include('work-orders.tabs.attendance')
            </div>
        @endif
        @if (array_key_exists('summary', $tabs))
            <div x-show="tab === 'summary'" x-cloak>
                @include('work-orders.tabs.summary')
            </div>
        @endif
        @if ($canSeeLedger)
            <div x-show="tab === 'ledger'" x-cloak>
                @include('work-orders.tabs.ledger')
            </div>
        @endif
        @if ($canSeeCompanyLedger)
            <div x-show="tab === 'company-ledger'" x-cloak>
                @include('work-orders.tabs.company-ledger')
            </div>
        @endif
        <div x-show="tab === 'qc'" x-cloak>
            @include('work-orders.tabs.qc')
        </div>
        @if (array_key_exists('approvals', $tabs))
            <div x-show="tab === 'approvals'" x-cloak>
                @include('work-orders.tabs.approvals')
            </div>
        @endif
        <div x-show="tab === 'tickets'" x-cloak>
            @include('work-orders.tabs.tickets')
        </div>
        <div x-show="tab === 'discussion'" x-cloak>
            <x-discussion-card
                :conversation="$discussion"
                title="Work Order Discussion"
                :subtitle="$workOrder->client->canAccessWorkOrderDiscussion()
                    ? 'The client has been granted access - they can view and send messages here too.'
                    : 'Internal notes and conversation about this record - not visible to the client.'"
            />
        </div>
    </div>
</x-app-layout>
