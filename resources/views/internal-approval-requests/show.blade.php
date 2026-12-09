<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="$iar->request_no.' - '.$iar->title" subtitle="Internal Approval Request">
            <x-slot name="actions">
                <x-link-button :href="route('internal-approval-requests.index')" variant="secondary">Back</x-link-button>
                @if ($iar->status === 'approved')
                    <x-link-button :href="route('internal-approval-requests.pdf', $iar)">
                        <x-icon name="download" class="mr-1 h-4 w-4" /> Download Approved PDF
                    </x-link-button>
                @endif
                @if ($canRemove || $canWithdraw)
                    <form method="POST" action="{{ route('internal-approval-requests.destroy', $iar) }}" onsubmit="return confirm('{{ $canRemove ? 'Remove this approval request? It will disappear from every list; Admin keeps it on record.' : 'Withdraw this approval request?' }}')">
                        @csrf
                        @method('DELETE')
                        <x-danger-button>{{ $canRemove ? 'Remove' : 'Withdraw' }}</x-danger-button>
                    </form>
                @endif
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-card>
                <div class="mb-4 flex items-center justify-between">
                    <h3 class="text-sm font-semibold text-gray-500">Request Details</h3>
                    <x-badge :status="$iar->status" />
                </div>
                <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                    <div><dt class="text-xs text-gray-400">From</dt><dd class="font-medium">{{ $iar->requestedBy?->name ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-gray-400">Sent To</dt><dd class="font-medium">{{ $iar->assignedTo?->name ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-gray-400">Requested On</dt><dd class="font-medium">{{ $iar->created_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</dd></div>
                    <div><dt class="text-xs text-gray-400">Submission Round</dt><dd class="font-medium">{{ $iar->submission_round }}</dd></div>
                    @if ($iar->responded_at)
                        <div><dt class="text-xs text-gray-400">Last Response</dt><dd class="font-medium">{{ $iar->respondedBy?->name ?? '—' }}, {{ $iar->responded_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</dd></div>
                    @endif
                    @if ($iar->response_note)
                        <div><dt class="text-xs text-gray-400">Response Note</dt><dd class="font-medium">{{ $iar->response_note }}</dd></div>
                    @endif
                </dl>
                @if ($iar->description)
                    <div class="mt-4 border-t border-gray-100 pt-4 dark:border-gray-800">
                        <p class="mb-1 text-xs text-gray-400">Description</p>
                        <p class="whitespace-pre-line text-sm text-gray-700 dark:text-gray-300">{{ $iar->description }}</p>
                    </div>
                @endif

                @if ($canApprove || $canReject || $canModify)
                    <form method="POST" action="{{ route('internal-approval-requests.review', $iar) }}" class="mt-4 space-y-2 border-t border-gray-100 pt-4 dark:border-gray-800">
                        @csrf
                        <x-textarea-input name="response_note" rows="2" class="w-full" placeholder="Note (optional)"></x-textarea-input>
                        <div class="flex flex-wrap gap-2">
                            @if ($canApprove)
                                <button name="status" value="approved" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-500">Approve</button>
                            @endif
                            @if ($canModify)
                                <button name="status" value="modification_requested" class="rounded-lg border border-amber-200 px-4 py-2 text-sm font-semibold text-amber-600 hover:bg-amber-50 dark:border-amber-500/30 dark:hover:bg-amber-500/10">Request Modification</button>
                            @endif
                            @if ($canReject)
                                <button name="status" value="rejected" class="rounded-lg border border-rose-200 px-4 py-2 text-sm font-semibold text-rose-600 hover:bg-rose-50 dark:border-rose-500/30 dark:hover:bg-rose-500/10">Reject</button>
                            @endif
                        </div>
                    </form>
                @endif
            </x-card>

            @if ($canResubmit)
                <x-card id="resubmit">
                    <h3 class="mb-1 text-sm font-semibold text-gray-500">Edit &amp; Resubmit</h3>
                    <p class="mb-4 text-xs text-gray-400">Earlier rounds and their attachments stay on the history. Files added here are filed under round {{ $iar->submission_round + 1 }}.</p>
                    <form method="POST" action="{{ route('internal-approval-requests.resubmit', $iar) }}" enctype="multipart/form-data" class="space-y-3">
                        @csrf
                        @method('PUT')
                        <div>
                            <x-input-label for="resubmit_title" value="Title" />
                            <x-text-input id="resubmit_title" name="title" class="mt-1 w-full" value="{{ old('title', $iar->title) }}" required />
                        </div>
                        <div>
                            <x-input-label for="resubmit_description" value="Description" />
                            <x-textarea-input id="resubmit_description" name="description" rows="3" class="mt-1 w-full">{{ old('description', $iar->description) }}</x-textarea-input>
                        </div>
                        <div>
                            <x-input-label for="resubmit_files" value="Add Attachments (optional)" />
                            <input id="resubmit_files" type="file" name="files[]" multiple class="mt-1 block w-full text-xs">
                        </div>
                        <x-primary-button>Resubmit</x-primary-button>
                    </form>
                </x-card>
            @endif

            <x-card>
                <h3 class="mb-4 text-sm font-semibold text-gray-500">Attachments</h3>
                @error('files')<p class="mb-2 text-xs text-rose-600">{{ $message }}</p>@enderror
                @forelse ($attachmentsByRound as $round => $files)
                    <div class="mb-4 last:mb-0">
                        <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-400">{{ $round === 1 ? 'Original Submission' : 'Resubmission '.($round - 1) }} (Round {{ $round }})</p>
                        <ul class="divide-y divide-gray-100 rounded-lg border border-gray-100 dark:divide-gray-800 dark:border-gray-800">
                            @foreach ($files as $file)
                                <li class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-sm" data-attachment="{{ $file->id }}">
                                    <span class="flex items-center gap-2">
                                        <x-icon name="paperclip" class="h-4 w-4 text-gray-400" />
                                        <span class="text-gray-700 dark:text-gray-200">{{ $file->file_name }}</span>
                                        <span class="text-xs text-gray-400">{{ $file->human_readable_size }} &middot; {{ $file->getCustomProperty('uploaded_by_name', '—') }} &middot; {{ $file->created_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</span>
                                    </span>
                                    <span class="flex items-center gap-3">
                                        <a href="{{ route('internal-approval-requests.attachments.download', [$iar, $file, 'inline' => 1]) }}" target="_blank" class="text-xs font-medium text-indigo-600 hover:underline">View</a>
                                        <a href="{{ route('internal-approval-requests.attachments.download', [$iar, $file]) }}" class="inline-flex items-center gap-0.5 text-xs font-medium text-indigo-600 hover:underline"><x-icon name="download" class="h-3 w-3" /> Download</a>
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @empty
                    <p class="text-sm text-gray-400">No attachments.</p>
                @endforelse

                @if ($canAddAttachments && ! $canResubmit)
                    <form method="POST" action="{{ route('internal-approval-requests.attachments.store', $iar) }}" enctype="multipart/form-data" class="mt-4 flex flex-wrap items-center gap-2 border-t border-gray-100 pt-4 dark:border-gray-800">
                        @csrf
                        <input type="file" name="files[]" multiple required class="block flex-1 text-xs">
                        <x-primary-button>Upload</x-primary-button>
                    </form>
                @endif
            </x-card>
        </div>

        <x-card>
            <h3 class="mb-4 text-sm font-semibold text-gray-500">Approval History</h3>
            <ol class="relative space-y-4 border-l border-gray-200 pl-4 dark:border-gray-700">
                @forelse ($iar->histories as $history)
                    <li>
                        <span class="absolute -left-1.5 mt-1.5 h-3 w-3 rounded-full border-2 border-white {{ match ($history->action) { 'approved' => 'bg-emerald-500', 'rejected', 'removed' => 'bg-rose-500', 'modification_requested' => 'bg-amber-500', default => 'bg-indigo-500' } }} dark:border-gray-900"></span>
                        <p class="text-sm font-medium text-gray-800 dark:text-gray-200">{{ $history->actionLabel() }} <span class="text-xs font-normal text-gray-400">&middot; Round {{ $history->round }}</span></p>
                        <p class="text-xs text-gray-400">{{ $history->user?->name ?? '—' }}, {{ $history->created_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</p>
                        @if ($history->title && in_array($history->action, ['submitted', 'resubmitted'], true))
                            <p class="mt-1 text-xs text-gray-600 dark:text-gray-300">"{{ $history->title }}"</p>
                        @endif
                        @if ($history->note)
                            <p class="mt-1 text-xs text-gray-600 dark:text-gray-300">{{ $history->note }}</p>
                        @endif
                    </li>
                @empty
                    <li class="text-sm text-gray-400">No history recorded.</li>
                @endforelse
            </ol>
        </x-card>
    </div>
</x-app-layout>
