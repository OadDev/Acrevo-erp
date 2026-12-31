<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="'Remove Site '.$site->site_no" :subtitle="$client?->name ?? 'Removed client'">
            <x-slot name="actions">
                <a href="{{ route('sites.show', $site) }}" class="rounded-lg border border-gray-200 px-4 py-2 text-sm font-semibold text-gray-600 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">Back to Site</a>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="mx-auto max-w-4xl space-y-6">
        <x-card>
            <h3 class="mb-1 text-sm font-semibold text-gray-700 dark:text-gray-200">Work orders filed under this site ({{ $workOrders->count() }})</h3>
            <p class="mb-4 text-xs text-gray-500">A site can only be removed once nothing is filed under it. A work order counts as active until its status is Completed or Cancelled - its current status and the last status change are shown below so you can see why it is still active. These work orders will be removed together with the site.</p>
            @if ($workOrders->isEmpty())
                <p class="text-sm text-gray-500">No work orders - the site can be removed directly.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm" data-blocking-work-orders>
                        <thead class="text-left text-xs uppercase text-gray-400">
                            <tr><th class="py-2 pr-3">Work Order</th><th class="py-2 pr-3">Status</th><th class="py-2 pr-3">Created</th><th class="py-2">Last status change</th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($workOrders as $workOrder)
                                @php $lastLog = $workOrder->statusLogs->first(); @endphp
                                <tr>
                                    <td class="py-2 pr-3">
                                        <a href="{{ route('work-orders.show', $workOrder) }}" class="font-medium text-indigo-600 hover:underline">{{ $workOrder->work_order_no }}</a>
                                        <div class="text-xs text-gray-500">{{ $workOrder->title }}</div>
                                    </td>
                                    <td class="py-2 pr-3"><x-badge :status="$workOrder->status" /></td>
                                    <td class="py-2 pr-3 text-xs text-gray-500">{{ $workOrder->created_at?->format('d M Y') }}</td>
                                    <td class="py-2 text-xs text-gray-500">
                                        @if ($lastLog)
                                            {{ str_replace('_', ' ', $lastLog->from_status ?? 'new') }} → {{ str_replace('_', ' ', $lastLog->to_status) }}, {{ $lastLog->changed_at?->format('d M Y, h:i A') }}
                                            @if ($lastLog->remarks)<div class="italic">"{{ $lastLog->remarks }}"</div>@endif
                                        @else
                                            Never moved past its starting status.
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-card>

        <x-card>
            <h3 class="mb-1 text-sm font-semibold text-gray-700 dark:text-gray-200">Client: {{ $client?->name ?? '—' }}</h3>
            @if ($clientRemovable)
                <p class="text-xs text-gray-500">Nothing else is linked to this client, so they can be removed too, together with their {{ $enquiries->count() }} enquir{{ $enquiries->count() === 1 ? 'y' : 'ies' }} and {{ $quotations->count() }} quotation(s).</p>
            @elseif ($client)
                <p class="text-xs text-amber-700 dark:text-amber-400">The client will be kept because {{ implode(' Also, ', $clientBlockers) }}</p>
            @endif
        </x-card>

        <x-card>
            <form method="POST" action="{{ route('sites.removal.destroy', $site) }}" class="space-y-4" onsubmit="return confirm('This permanently removes the items listed above. Continue?')">
                @csrf
                @method('DELETE')
                @if ($clientRemovable)
                    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                        <input type="checkbox" name="remove_client" value="1" checked class="rounded border-gray-300 text-rose-600 focus:ring-rose-500">
                        Also remove client <strong>{{ $client->name }}</strong> with their enquiries and quotations
                    </label>
                @endif
                <div>
                    <x-input-label for="confirm_site_no" :value="'Type '.$site->site_no.' to confirm'" />
                    <x-text-input id="confirm_site_no" name="confirm_site_no" class="mt-1 w-full max-w-xs" autocomplete="off" required />
                </div>
                <p class="text-xs text-gray-500">Invoices, payments and other finance records are never removed by this action.</p>
                <button class="rounded-lg bg-rose-600 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-500">
                    Remove Site{{ $workOrders->isNotEmpty() ? ' and '.$workOrders->count().' Work Order(s)' : '' }}{{ $clientRemovable ? ' (and Client)' : '' }}
                </button>
            </form>
        </x-card>
    </div>
</x-app-layout>
