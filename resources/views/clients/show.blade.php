<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="$client->name" :subtitle="$client->client_code">
            <x-slot name="actions">
                @can('clients.manage')
                    <x-link-button :href="route('clients.edit', $client)" variant="secondary">Edit</x-link-button>
                @endcan
                @can('enquiries.create')
                    <x-link-button :href="route('enquiries.create', ['client_id' => $client->id])">New Enquiry</x-link-button>
                @endcan
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <x-card class="lg:col-span-1">
            <h3 class="mb-4 text-sm font-semibold text-gray-500">Contact Details</h3>
            <dl class="space-y-3 text-sm">
                <div><dt class="text-gray-400">Phone</dt><dd class="text-gray-800 dark:text-gray-200">{{ $client->phone ?: '—' }}</dd></div>
                <div><dt class="text-gray-400">Email</dt><dd class="text-gray-800 dark:text-gray-200">{{ $client->email ?: '—' }}</dd></div>
                <div><dt class="text-gray-400">Address</dt><dd class="text-gray-800 dark:text-gray-200">{{ $client->address ?: '—' }}, {{ $client->city }} {{ $client->state }}</dd></div>
                <div><dt class="text-gray-400">GSTIN</dt><dd class="text-gray-800 dark:text-gray-200">{{ $client->gstin ?: '—' }}</dd></div>
                <div><dt class="text-gray-400">Assigned Sales</dt><dd class="text-gray-800 dark:text-gray-200">{{ $client->assignedSales?->name ?? '—' }}</dd></div>
            </dl>

            <div class="mt-6 border-t border-gray-100 pt-4 dark:border-gray-800">
                <h3 class="mb-3 text-sm font-semibold text-gray-500">Client Portal</h3>
                @if ($client->clientLogin)
                    <p class="text-sm text-emerald-600 dark:text-emerald-400">Portal access active — {{ $client->clientLogin->user->email }}</p>
                @else
                    @can('clients.manage')
                        <form method="POST" action="{{ route('clients.portal-access', $client) }}" onsubmit="return confirm('Create portal login for {{ $client->email }}?')">
                            @csrf
                            <x-primary-button type="submit">Generate Portal Access</x-primary-button>
                        </form>
                        @unless ($client->email)
                            <p class="mt-2 text-xs text-gray-400">Add an email address first.</p>
                        @endunless
                    @endcan
                @endif
            </div>

            @can('clients.manage')
                @if ($client->clientLogin)
                    <div class="mt-6 border-t border-gray-100 pt-4 dark:border-gray-800">
                        <h3 class="mb-1 text-sm font-semibold text-gray-500">Portal Section Permissions</h3>
                        <p class="mb-3 text-xs text-gray-400">Choose which sections this client can see on their work orders in the portal.</p>
                        <form method="POST" action="{{ route('clients.portal-permissions', $client) }}" x-data="{ unrestricted: {{ $client->visible_sections === null ? 'true' : 'false' }} }">
                            @csrf
                            @method('PUT')
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" name="unrestricted" value="1" x-model="unrestricted" class="rounded border-gray-300 text-indigo-600">
                                All sections visible (no restriction)
                            </label>
                            <div class="mt-3 space-y-2" x-show="!unrestricted" x-cloak>
                                @foreach (\App\Support\ClientPortalSections::SECTIONS as $key => $label)
                                    <label class="flex items-center gap-2 text-sm">
                                        <input type="checkbox" name="visible_sections[]" value="{{ $key }}" class="rounded border-gray-300 text-indigo-600"
                                            @checked($client->visible_sections !== null && in_array($key, $client->visible_sections, true))>
                                        {{ $label }}
                                    </label>
                                @endforeach
                            </div>

                            <div class="mt-4 border-t border-gray-100 pt-3 dark:border-gray-800">
                                <label class="flex items-center gap-2 text-sm">
                                    <input type="checkbox" name="work_order_discussion_access" value="1" class="rounded border-gray-300 text-indigo-600"
                                        @checked($client->work_order_discussion_access)>
                                    Allow this client to participate in Work Order Discussion
                                </label>
                                <p class="mt-1 text-xs text-gray-400">Lets this client view and send messages in the Discussion tab of their own work orders. Off by default, even for unrestricted clients.</p>
                            </div>

                            <x-primary-button class="mt-4">Save Permissions</x-primary-button>
                        </form>
                    </div>
                @endif
            @endcan
        </x-card>

        <div class="space-y-6 lg:col-span-2">
            <x-card>
                <div class="mb-4 flex items-center justify-between">
                    <h3 class="text-sm font-semibold text-gray-500">Sites</h3>
                    @can('work_orders.edit')
                        <x-link-button :href="route('sites.create', ['client_id' => $client->id])" variant="secondary" class="text-xs">+ Add Site</x-link-button>
                    @endcan
                </div>
                @forelse ($client->sites as $site)
                    <a href="{{ route('sites.show', $site) }}" class="flex items-center justify-between border-b border-gray-100 py-2 text-sm last:border-0 dark:border-gray-800">
                        <span class="text-gray-700 dark:text-gray-300">{{ $site->site_no }} — {{ collect([$site->address, $site->city])->filter()->join(', ') ?: 'No address on file' }}</span>
                        <span class="text-xs text-gray-400">{{ $site->work_orders_count ?? $site->workOrders()->count() }} work order(s)</span>
                    </a>
                @empty
                    <p class="text-sm text-gray-400">No sites yet.</p>
                @endforelse
            </x-card>

            <x-card>
                <h3 class="mb-4 text-sm font-semibold text-gray-500">Enquiries</h3>
                @forelse ($client->enquiries->filter(fn ($e) => $e->isVisibleTo(auth()->user())) as $enquiry)
                    <a href="{{ route('enquiries.show', $enquiry) }}" class="flex items-center justify-between border-b border-gray-100 py-2 text-sm last:border-0 dark:border-gray-800">
                        <span class="text-gray-700 dark:text-gray-300">{{ $enquiry->enquiry_no }} — {{ $enquiry->service_type }}</span>
                        <x-badge :status="$enquiry->status" />
                    </a>
                @empty
                    <p class="text-sm text-gray-400">No enquiries yet.</p>
                @endforelse
            </x-card>

            <x-card>
                <h3 class="mb-4 text-sm font-semibold text-gray-500">Work Orders</h3>
                @forelse ($client->workOrders as $workOrder)
                    <a href="{{ route('work-orders.show', $workOrder) }}" class="flex items-center justify-between border-b border-gray-100 py-2 text-sm last:border-0 dark:border-gray-800">
                        <span class="text-gray-700 dark:text-gray-300">{{ $workOrder->work_order_no }} — {{ $workOrder->title }}</span>
                        <x-badge :status="$workOrder->status" />
                    </a>
                @empty
                    <p class="text-sm text-gray-400">No work orders yet.</p>
                @endforelse
            </x-card>

            <x-discussion-card :conversation="$discussion" />
        </div>
    </div>
</x-app-layout>
