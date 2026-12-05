<x-app-layout>
    <x-slot name="header">
        <x-page-header title="Payment Approval Requests" subtitle="Request, review, and track approval for company payments." />
    </x-slot>

    <div class="space-y-6">
        @if ($counts !== null)
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                @foreach (['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'paid' => 'Paid'] as $key => $label)
                    <a href="{{ route('payment-approval-requests.index', array_merge(request()->except('status'), ['status' => $key === 'pending' ? 'pending' : $key])) }}">
                        <x-card class="text-center">
                            <p class="text-xs font-semibold uppercase tracking-wide text-gray-400">{{ $label }}</p>
                            <p class="mt-1 text-2xl font-bold text-gray-800 dark:text-gray-100">{{ $counts[$key] }}</p>
                        </x-card>
                    </a>
                @endforeach
            </div>
        @endif

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                @if ($dashboard !== null)
                    <x-card :padded="false">
                        <form method="GET" action="{{ route('payment-approval-requests.index') }}" class="grid grid-cols-2 gap-2 p-4 sm:grid-cols-4">
                            <x-select-input name="site_id" class="text-sm" onchange="this.form.submit()">
                                <option value="">All Sites</option>
                                @foreach ($sites as $site)
                                    <option value="{{ $site->id }}" @selected(request('site_id') === $site->id)>{{ $site->site_no }}</option>
                                @endforeach
                            </x-select-input>
                            <x-select-input name="work_order_id" class="text-sm" onchange="this.form.submit()">
                                <option value="">All Work Orders</option>
                                @foreach ($workOrders as $workOrder)
                                    <option value="{{ $workOrder->id }}" @selected(request('work_order_id') === $workOrder->id)>{{ $workOrder->work_order_no }}</option>
                                @endforeach
                            </x-select-input>
                            <x-select-input name="category" class="text-sm" onchange="this.form.submit()">
                                <option value="">All Categories</option>
                                @foreach ($categories as $category)
                                    <option value="{{ $category }}" @selected(request('category') === $category)>{{ $category }}</option>
                                @endforeach
                            </x-select-input>
                            <x-select-input name="status" class="text-sm" onchange="this.form.submit()">
                                <option value="">All Statuses</option>
                                @foreach (['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'clarification_requested' => 'Clarification Requested', 'paid' => 'Paid'] as $value => $label)
                                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                                @endforeach
                            </x-select-input>
                            <div>
                                <label class="text-[11px] text-gray-400">From</label>
                                <x-text-input type="date" name="from" value="{{ request('from') }}" class="w-full text-sm" onchange="this.form.submit()" />
                            </div>
                            <div>
                                <label class="text-[11px] text-gray-400">To</label>
                                <x-text-input type="date" name="to" value="{{ request('to') }}" class="w-full text-sm" onchange="this.form.submit()" />
                            </div>
                            <div class="col-span-2 flex items-end justify-end gap-2">
                                @if (request()->hasAny(['site_id', 'work_order_id', 'category', 'status', 'from', 'to']))
                                    <x-link-button :href="route('payment-approval-requests.index')" variant="secondary">Clear Filters</x-link-button>
                                @endif
                                <x-link-button :href="route('payment-approval-requests.export-pdf', request()->only(['site_id', 'work_order_id', 'category', 'status', 'from', 'to']))">
                                    <x-icon name="download" class="h-4 w-4" /> Export PDF
                                </x-link-button>
                            </div>
                        </form>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-100 text-sm dark:divide-gray-800">
                                <thead class="bg-gray-50 dark:bg-gray-800/50">
                                    <tr class="text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                        <th class="px-4 py-2">Request #</th>
                                        <th class="px-4 py-2">Site / WO</th>
                                        <th class="px-4 py-2">Amount</th>
                                        <th class="px-4 py-2">Purpose</th>
                                        <th class="px-4 py-2">Requested By</th>
                                        <th class="px-4 py-2">Status</th>
                                        <th class="px-4 py-2"></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                    @forelse ($dashboard as $par)
                                        <tr>
                                            <td class="px-4 py-2 font-medium text-gray-800 dark:text-gray-200">{{ $par->request_no }}</td>
                                            <td class="px-4 py-2 text-gray-500">
                                                {{ $par->site?->site_no ?? '—' }}
                                                @if ($par->workOrder)
                                                    <span class="block text-xs text-gray-400">{{ $par->workOrder->work_order_no }}</span>
                                                @endif
                                            </td>
                                            <td class="px-4 py-2 text-gray-500">₹{{ number_format($par->amount, 2) }}</td>
                                            <td class="px-4 py-2 text-gray-500">
                                                {{ $par->purpose }}
                                                @if ($par->category)
                                                    <span class="block text-xs text-gray-400">{{ $par->category }}</span>
                                                @endif
                                            </td>
                                            <td class="px-4 py-2 text-gray-500">{{ $par->requestedBy?->name ?? '—' }}</td>
                                            <td class="px-4 py-2">
                                                <x-badge :status="$par->status" />
                                                @if ($par->response_note)
                                                    <p class="mt-1 text-xs text-gray-400">{{ $par->response_note }}</p>
                                                @endif
                                                @include('payment-approval-requests._payment-details', ['par' => $par])
                                            </td>
                                            <td class="px-4 py-2">
                                                @if ($par->isAwaitingReview() && ($canApprove || $canReject || $canClarify))
                                                    <form method="POST" action="{{ route('payment-approval-requests.review', $par) }}" class="flex flex-wrap items-center gap-1">
                                                        @csrf
                                                        <x-text-input name="response_note" placeholder="Note (optional)" class="w-28 text-xs" />
                                                        @if ($canApprove)
                                                            <button name="status" value="approved" class="rounded-lg bg-emerald-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-emerald-500">Approve</button>
                                                        @endif
                                                        @if ($canClarify)
                                                            <button name="status" value="clarification_requested" class="rounded-lg border border-amber-200 px-2.5 py-1 text-xs font-semibold text-amber-600 hover:bg-amber-50 dark:border-amber-500/30 dark:hover:bg-amber-500/10">Clarify</button>
                                                        @endif
                                                        @if ($canReject)
                                                            <button name="status" value="rejected" class="rounded-lg border border-rose-200 px-2.5 py-1 text-xs font-semibold text-rose-600 hover:bg-rose-50 dark:border-rose-500/30 dark:hover:bg-rose-500/10">Reject</button>
                                                        @endif
                                                    </form>
                                                @elseif ($par->status === 'approved' && $canMarkPaid)
                                                    @include('payment-approval-requests._mark-paid-modal', ['par' => $par])
                                                @endif
                                                @if ($canRemove)
                                                    <form method="POST" action="{{ route('payment-approval-requests.destroy', $par) }}" class="mt-1" onsubmit="return confirm('Remove payment request {{ $par->request_no }}? Use this only for requests created by mistake.')">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button class="text-xs font-medium text-rose-600 hover:underline">Remove</button>
                                                    </form>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="7" class="px-4 py-6 text-center text-gray-400">No payment approval requests match these filters.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </x-card>
                    <div>{{ $dashboard->links() }}</div>
                @endif

                <x-card :padded="false">
                    <h3 class="p-4 pb-0 text-sm font-semibold text-gray-500">My Requests</h3>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-100 text-sm dark:divide-gray-800">
                            <thead class="bg-gray-50 dark:bg-gray-800/50">
                                <tr class="text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                    <th class="px-4 py-2">Request #</th>
                                    <th class="px-4 py-2">Amount</th>
                                    <th class="px-4 py-2">Purpose</th>
                                    <th class="px-4 py-2">Status</th>
                                    <th class="px-4 py-2"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @forelse ($myRequests as $par)
                                    <tr>
                                        <td class="px-4 py-2 font-medium text-gray-800 dark:text-gray-200">{{ $par->request_no }}</td>
                                        <td class="px-4 py-2 text-gray-500">₹{{ number_format($par->amount, 2) }}</td>
                                        <td class="px-4 py-2 text-gray-500">{{ $par->purpose }}</td>
                                        <td class="px-4 py-2">
                                            <x-badge :status="$par->status" />
                                            @if ($par->response_note)
                                                <p class="mt-1 text-xs text-gray-400">{{ $par->response_note }}</p>
                                            @endif
                                            @include('payment-approval-requests._payment-details', ['par' => $par])
                                        </td>
                                        <td class="px-4 py-2">
                                            <div class="flex flex-wrap items-center gap-2">
                                                @if ($par->status === 'clarification_requested')
                                                    <form method="POST" action="{{ route('payment-approval-requests.resubmit', $par) }}" class="flex flex-wrap items-center gap-1">
                                                        @csrf
                                                        @method('PUT')
                                                        <x-text-input name="amount" type="number" step="0.01" value="{{ $par->amount }}" class="w-20 text-xs" required />
                                                        <x-text-input name="purpose" value="{{ $par->purpose }}" class="w-28 text-xs" required />
                                                        <input type="hidden" name="category" value="{{ $par->category }}">
                                                        <input type="hidden" name="beneficiary" value="{{ $par->beneficiary }}">
                                                        <input type="hidden" name="remarks" value="{{ $par->remarks }}">
                                                        <button class="rounded-lg bg-indigo-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-indigo-500">Resubmit</button>
                                                    </form>
                                                @endif
                                                @if (! in_array($par->status, ['approved', 'rejected', 'paid'], true))
                                                    <form method="POST" action="{{ route('payment-approval-requests.destroy', $par) }}" onsubmit="return confirm('Withdraw this payment approval request?')">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button class="text-xs font-medium text-rose-600 hover:underline">Withdraw</button>
                                                    </form>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="px-4 py-6 text-center text-gray-400">You haven't submitted any payment approval requests yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </x-card>
            </div>

            <x-card>
                <h3 class="mb-4 text-sm font-semibold text-gray-500">Request a Payment Approval</h3>
                @if ($canCreate)
                    <form method="POST" action="{{ route('payment-approval-requests.store') }}" enctype="multipart/form-data" class="space-y-3">
                        @csrf
                        <div>
                            <x-input-label for="work_order_id" value="Work Order (optional)" />
                            <x-select-input id="work_order_id" name="work_order_id" class="mt-1 w-full">
                                <option value="">None</option>
                                @foreach ($workOrders as $workOrder)
                                    <option value="{{ $workOrder->id }}">{{ $workOrder->work_order_no }}</option>
                                @endforeach
                            </x-select-input>
                        </div>
                        <div>
                            <x-input-label for="site_id" value="Site (optional, if not Work-Order-specific)" />
                            <x-select-input id="site_id" name="site_id" class="mt-1 w-full">
                                <option value="">None - general company expense</option>
                                @foreach ($sites as $site)
                                    <option value="{{ $site->id }}">{{ $site->site_no }}</option>
                                @endforeach
                            </x-select-input>
                        </div>
                        <div>
                            <x-input-label for="amount" value="Amount" />
                            <x-text-input id="amount" type="number" step="0.01" name="amount" class="mt-1 w-full" required />
                        </div>
                        <div>
                            <x-input-label for="purpose" value="Purpose" />
                            <x-text-input id="purpose" name="purpose" class="mt-1 w-full" required />
                        </div>
                        <x-text-input name="category" class="w-full" placeholder="Category (e.g. material, labour)" />
                        <x-text-input name="beneficiary" class="w-full" placeholder="Beneficiary / Vendor" />
                        <x-textarea-input name="remarks" rows="2" class="w-full" placeholder="Remarks (optional)"></x-textarea-input>
                        <div>
                            <x-input-label for="bills" value="Attach Bills (optional)" />
                            <input id="bills" type="file" name="bills[]" multiple class="mt-1 w-full text-sm">
                        </div>
                        <x-primary-button class="w-full justify-center">Submit Request</x-primary-button>
                    </form>
                @else
                    <p class="text-sm text-gray-400">You don't have permission to request payment approvals. Ask an Admin to grant it.</p>
                @endif
            </x-card>
        </div>
    </div>
</x-app-layout>
