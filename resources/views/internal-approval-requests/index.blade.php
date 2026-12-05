<x-app-layout>
    <x-slot name="header">
        <x-page-header title="Internal Approval Requests" subtitle="Send and respond to internal approval requests between employees." />
    </x-slot>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            @if ($canView)
                <x-card :padded="false">
                    <div class="flex flex-wrap items-center justify-between gap-3 p-4">
                        <h3 class="text-sm font-semibold text-gray-500">All Requests</h3>
                        <form method="GET" action="{{ route('internal-approval-requests.index') }}">
                            <x-select-input name="status" class="text-sm" onchange="this.form.submit()">
                                <option value="">All Statuses</option>
                                @foreach (['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'modification_requested' => 'Modification Requested', 'resubmitted' => 'Resubmitted'] as $value => $label)
                                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                                @endforeach
                            </x-select-input>
                        </form>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-100 text-sm dark:divide-gray-800">
                            <thead class="bg-gray-50 dark:bg-gray-800/50">
                                <tr class="text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                    <th class="px-4 py-2">Request #</th>
                                    <th class="px-4 py-2">Title</th>
                                    <th class="px-4 py-2">From</th>
                                    <th class="px-4 py-2">To</th>
                                    <th class="px-4 py-2">Status</th>
                                    <th class="px-4 py-2"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @forelse ($allRequests as $iar)
                                    <tr>
                                        <td class="px-4 py-2 font-medium text-gray-800 dark:text-gray-200">{{ $iar->request_no }}</td>
                                        <td class="px-4 py-2 text-gray-500">
                                            <a href="{{ route('internal-approval-requests.show', $iar) }}" class="text-indigo-600 hover:underline">{{ $iar->title }}</a>
                                            @include('internal-approval-requests._attachment-count', ['iar' => $iar])
                                        </td>
                                        <td class="px-4 py-2 text-gray-500">{{ $iar->requestedBy?->name ?? '—' }}</td>
                                        <td class="px-4 py-2 text-gray-500">{{ $iar->assignedTo?->name ?? '—' }}</td>
                                        <td class="px-4 py-2">
                                            <x-badge :status="$iar->status" />
                                            @if ($iar->responded_at)
                                                <p class="mt-1 text-xs text-gray-400">by {{ $iar->respondedBy?->name ?? '—' }}</p>
                                            @endif
                                        </td>
                                        <td class="px-4 py-2">
                                            @include('internal-approval-requests._row-actions', ['iar' => $iar])
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="px-4 py-6 text-center text-gray-400">No internal approval requests yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </x-card>
                <div>{{ $allRequests->links() }}</div>
            @endif

            @if ($canApprove || $canReject || $canModify)
                <x-card :padded="false">
                    <h3 class="p-4 pb-0 text-sm font-semibold text-gray-500">For My Review</h3>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-100 text-sm dark:divide-gray-800">
                            <thead class="bg-gray-50 dark:bg-gray-800/50">
                                <tr class="text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                    <th class="px-4 py-2">Title</th>
                                    <th class="px-4 py-2">From</th>
                                    <th class="px-4 py-2">Status</th>
                                    <th class="px-4 py-2"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @forelse ($forMyReview as $iar)
                                    <tr>
                                        <td class="px-4 py-2 font-medium text-gray-800 dark:text-gray-200">
                                            <a href="{{ route('internal-approval-requests.show', $iar) }}" class="text-indigo-600 hover:underline">{{ $iar->title }}</a>
                                            @include('internal-approval-requests._attachment-count', ['iar' => $iar])
                                            @if ($iar->description)
                                                <p class="mt-0.5 text-xs text-gray-400">{{ $iar->description }}</p>
                                            @endif
                                        </td>
                                        <td class="px-4 py-2 text-gray-500">{{ $iar->requestedBy?->name ?? '—' }}</td>
                                        <td class="px-4 py-2">
                                            <x-badge :status="$iar->status" />
                                            @if ($iar->response_note && ! $iar->isAwaitingReview())
                                                <p class="mt-1 text-xs text-gray-400">{{ $iar->response_note }}</p>
                                            @endif
                                        </td>
                                        <td class="px-4 py-2">
                                            @if ($iar->isAwaitingReview())
                                                <form method="POST" action="{{ route('internal-approval-requests.review', $iar) }}" class="flex flex-wrap items-center gap-1">
                                                    @csrf
                                                    <x-text-input name="response_note" placeholder="Note (optional)" class="w-32 text-xs" />
                                                    @if ($canApprove)
                                                        <button name="status" value="approved" class="rounded-lg bg-emerald-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-emerald-500">Approve</button>
                                                    @endif
                                                    @if ($canModify)
                                                        <button name="status" value="modification_requested" class="rounded-lg border border-amber-200 px-2.5 py-1 text-xs font-semibold text-amber-600 hover:bg-amber-50 dark:border-amber-500/30 dark:hover:bg-amber-500/10">Request Modification</button>
                                                    @endif
                                                    @if ($canReject)
                                                        <button name="status" value="rejected" class="rounded-lg border border-rose-200 px-2.5 py-1 text-xs font-semibold text-rose-600 hover:bg-rose-50 dark:border-rose-500/30 dark:hover:bg-rose-500/10">Reject</button>
                                                    @endif
                                                </form>
                                            @endif
                                            @include('internal-approval-requests._row-actions', ['iar' => $iar])
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="px-4 py-6 text-center text-gray-400">Nothing waiting on your review.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </x-card>
            @endif

            <x-card :padded="false">
                <h3 class="p-4 pb-0 text-sm font-semibold text-gray-500">Sent By Me</h3>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-100 text-sm dark:divide-gray-800">
                        <thead class="bg-gray-50 dark:bg-gray-800/50">
                            <tr class="text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                <th class="px-4 py-2">Title</th>
                                <th class="px-4 py-2">To</th>
                                <th class="px-4 py-2">Status</th>
                                <th class="px-4 py-2"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @forelse ($sentByMe as $iar)
                                <tr>
                                    <td class="px-4 py-2 font-medium text-gray-800 dark:text-gray-200">
                                        <a href="{{ route('internal-approval-requests.show', $iar) }}" class="text-indigo-600 hover:underline">{{ $iar->title }}</a>
                                        @include('internal-approval-requests._attachment-count', ['iar' => $iar])
                                    </td>
                                    <td class="px-4 py-2 text-gray-500">{{ $iar->assignedTo?->name ?? '—' }}</td>
                                    <td class="px-4 py-2">
                                        <x-badge :status="$iar->status" />
                                        @if ($iar->response_note)
                                            <p class="mt-1 text-xs text-gray-400">{{ $iar->response_note }}</p>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2">
                                        <div class="flex flex-wrap items-center gap-2">
                                            @if ($iar->status === 'modification_requested')
                                                <a href="{{ route('internal-approval-requests.show', $iar) }}#resubmit" class="rounded-lg bg-indigo-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-indigo-500">Edit &amp; Resubmit</a>
                                            @endif
                                            @if (! $canRemove && ! in_array($iar->status, ['approved', 'rejected'], true))
                                                <form method="POST" action="{{ route('internal-approval-requests.destroy', $iar) }}" onsubmit="return confirm('Withdraw this approval request?')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="text-xs font-medium text-rose-600 hover:underline">Withdraw</button>
                                                </form>
                                            @endif
                                            @include('internal-approval-requests._row-actions', ['iar' => $iar])
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="px-4 py-6 text-center text-gray-400">You haven't sent any approval requests yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-card>
        </div>

        <x-card>
            <h3 class="mb-4 text-sm font-semibold text-gray-500">Send Approval Request</h3>
            @if ($canCreate)
                <form method="POST" action="{{ route('internal-approval-requests.store') }}" enctype="multipart/form-data" class="space-y-3">
                    @csrf
                    <div>
                        <x-input-label for="assigned_to" value="Send To" />
                        <x-select-input id="assigned_to" name="assigned_to" class="mt-1 w-full" required>
                            <option value="">Select an employee</option>
                            @foreach ($assignableUsers as $assignableUser)
                                <option value="{{ $assignableUser->id }}">{{ $assignableUser->name }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                    <div>
                        <x-input-label for="title" value="Title" />
                        <x-text-input id="title" name="title" class="mt-1 w-full" required />
                    </div>
                    <x-textarea-input name="description" rows="3" class="w-full" placeholder="Description (optional)">{{ old('description') }}</x-textarea-input>
                    <div>
                        <x-input-label for="iar_files" value="Attachments (optional)" />
                        <input id="iar_files" type="file" name="files[]" multiple class="mt-1 block w-full text-xs">
                        <p class="mt-1 text-[11px] text-gray-400">Up to {{ \App\Models\InternalApprovalRequest::MAX_ATTACHMENTS_PER_UPLOAD }} files, 20MB each - PDF, images, Word, Excel, PowerPoint, ZIP, DWG.</p>
                        <x-input-error :messages="array_merge($errors->get('files'), $errors->get('files.*') ? collect($errors->get('files.*'))->flatten()->all() : [])" class="mt-1" />
                    </div>
                    <x-primary-button class="w-full justify-center">Send Request</x-primary-button>
                </form>
            @else
                <p class="text-sm text-gray-400">You don't have permission to send approval requests. Ask an Admin to grant it.</p>
            @endif
        </x-card>
    </div>
</x-app-layout>
