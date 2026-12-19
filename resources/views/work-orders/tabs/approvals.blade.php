<div class="grid grid-cols-1 gap-6 lg:grid-cols-3" x-data="{ editApproval: null }">
    <div class="space-y-3 lg:col-span-2">
        @can('approval_requests.edit')
            @if ($workOrder->approvalRequests->where('status', 'approved')->isNotEmpty())
                <div class="flex justify-end">
                    <a href="{{ route('work-orders.approval-requests.approved-pdf', $workOrder) }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-indigo-600 hover:text-indigo-500">
                        <x-icon name="download" class="h-4 w-4" /> Download All Approved (PDF)
                    </a>
                </div>
            @endif
        @endcan

        @forelse ($workOrder->approvalRequests as $approval)
            <x-card>
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-sm font-medium text-gray-800 dark:text-gray-200">{{ $approval->approval_no }} — {{ $approval->title }}</p>
                        <dl class="mt-1 grid grid-cols-2 gap-x-4 gap-y-0.5 text-xs text-gray-400 sm:grid-cols-4">
                            <div><dt class="inline text-gray-400">Raised By:</dt> <dd class="inline text-gray-600 dark:text-gray-300">{{ $approval->raisedByName() }}</dd></div>
                            <div><dt class="inline text-gray-400">Sent To:</dt> <dd class="inline text-gray-600 dark:text-gray-300">{{ $approval->sentToName() }}</dd></div>
                            <div><dt class="inline text-gray-400">Requested:</dt> <dd class="inline text-gray-600 dark:text-gray-300">{{ $approval->requestedAtIst() }}</dd></div>
                        </dl>
                    </div>
                    <div class="flex items-center gap-2">
                        <x-badge :status="$approval->status" />
                        @can('approval_requests.edit')
                            <a href="{{ route('work-orders.approval-requests.pdf', [$workOrder, $approval]) }}" class="text-xs font-medium text-indigo-600 hover:underline">PDF</a>
                            @if ($approval->getMedia('attachment')->isNotEmpty())
                                <a href="{{ route('work-orders.approval-requests.zip', [$workOrder, $approval]) }}" class="text-xs font-medium text-indigo-600 hover:underline">ZIP</a>
                            @endif
                        @endcan
                        @canany(['approval_requests.edit', 'approval_requests.delete'])
                            @can('approval_requests.edit')
                                <button type="button" @click="editApproval === '{{ $approval->id }}' ? editApproval = null : editApproval = '{{ $approval->id }}'" class="text-xs font-medium text-indigo-600 hover:underline">Edit</button>
                            @endcan
                            @can('approval_requests.delete')
                                <form method="POST" action="{{ route('work-orders.approval-requests.destroy', [$workOrder, $approval]) }}" onsubmit="return confirm('Remove this approval request?')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="text-xs font-medium text-rose-600 hover:underline">Delete</button>
                                </form>
                            @endcan
                        @endcanany
                    </div>
                </div>

                @can('approval_requests.edit')
                    <form method="POST" action="{{ route('work-orders.approval-requests.update', [$workOrder, $approval]) }}" x-show="editApproval === '{{ $approval->id }}'" x-cloak class="mt-2 space-y-2 rounded-lg border border-gray-100 p-2.5 dark:border-gray-800">
                        @csrf
                        @method('PUT')
                        <x-text-input name="title" value="{{ $approval->title }}" class="w-full text-xs" required />
                        <x-rich-text-input name="description">{!! $approval->description !!}</x-rich-text-input>
                        <button class="w-full rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">Save</button>
                    </form>
                @endif

                @if ($approval->description)
                    <div class="rich-text-content mt-2 text-sm text-gray-600 dark:text-gray-300">{!! $approval->description !!}</div>
                @endif

                @if ($approval->getMedia('attachment')->isNotEmpty())
                    <div class="mt-2 flex flex-wrap gap-2">
                        @foreach ($approval->getMedia('attachment') as $attachment)
                            <a href="{{ $attachment->getUrl() }}" target="_blank" class="inline-flex items-center gap-1.5 text-sm text-indigo-600 hover:underline">
                                <x-icon name="paperclip" class="h-4 w-4" /> {{ $attachment->file_name }}
                            </a>
                        @endforeach
                    </div>
                @endif

                @if ($approval->status !== 'pending')
                    <div class="mt-3 rounded-lg border border-gray-100 bg-gray-50 px-3 py-2 text-sm dark:border-gray-800 dark:bg-gray-900">
                        <p class="font-medium text-gray-700 dark:text-gray-300">{{ Str::title($approval->status) }} by {{ $approval->respondedBy?->name ?? '—' }}</p>
                        @if ($approval->response_note)
                            <p class="text-gray-500">{{ $approval->response_note }}</p>
                        @endif
                    </div>
                @elseif ($approval->direction === 'client_to_company')
                    @can('approval_requests.edit')
                        <form method="POST" action="{{ route('work-orders.approval-requests.respond', [$workOrder, $approval]) }}" class="mt-3 flex flex-wrap items-end gap-2 border-t border-gray-100 pt-3 dark:border-gray-800">
                            @csrf
                            <div class="flex-1">
                                <x-input-label value="Response Note (optional)" />
                                <x-text-input name="response_note" class="mt-1 w-full" />
                            </div>
                            <button name="status" value="approved" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-500">Approve</button>
                            <button name="status" value="rejected" class="rounded-lg border border-rose-200 px-4 py-2 text-sm font-semibold text-rose-600 hover:bg-rose-50 dark:border-rose-500/30 dark:hover:bg-rose-500/10">Reject</button>
                        </form>
                    @endcan
                @else
                    <p class="mt-3 border-t border-gray-100 pt-3 text-xs text-gray-400 dark:border-gray-800">Awaiting the client's response.</p>
                @endif

                <div class="mt-3 border-t border-gray-100 pt-3 dark:border-gray-800">
                    <div class="mb-2 flex items-center justify-between gap-2">
                        <p class="text-xs font-semibold uppercase tracking-wide text-gray-400">Discussion</p>
                        <div class="flex items-center gap-1">
                            @if ($approval->comments->isNotEmpty())
                                @can('approval_requests.edit')
                                    <a href="{{ route('work-orders.approval-requests.discussion.pdf', [$workOrder, $approval]) }}" class="rounded-lg px-2.5 py-1.5 text-xs font-medium text-indigo-600 hover:bg-indigo-50 dark:hover:bg-indigo-500/10" title="Download the whole discussion as a PDF" data-discussion-pdf>Discussion PDF</a>
                                    <a href="{{ route('work-orders.approval-requests.discussion.zip', [$workOrder, $approval]) }}" class="rounded-lg px-2.5 py-1.5 text-xs font-medium text-indigo-600 hover:bg-indigo-50 dark:hover:bg-indigo-500/10" title="Download every file shared in the discussion" data-discussion-zip>Discussion ZIP</a>
                                @endcan
                            @endif
                            <x-clear-chat-button :thread="$approval" />
                        </div>
                    </div>
                    <div class="space-y-2">
                        @forelse ($approval->comments as $comment)
                            <x-comment-thread-item
                                :comment="$comment"
                                :update-url="route('work-orders.approval-requests.comments.update', [$workOrder, $approval, $comment])"
                                :destroy-url="route('work-orders.approval-requests.comments.destroy', [$workOrder, $approval, $comment])"
                                :media-destroy-urls="$comment->getMedia('attachments')->mapWithKeys(fn ($m) => [$m->id => route('work-orders.approval-requests.comments.media.destroy', [$workOrder, $approval, $comment, $m])])"
                            />
                        @empty
                            <p class="text-sm text-gray-400">No comments yet.</p>
                        @endforelse
                    </div>
                    @can('approval_requests.edit')
                        <form method="POST" action="{{ route('work-orders.approval-requests.comments.store', [$workOrder, $approval]) }}" enctype="multipart/form-data" class="mt-3 space-y-2">
                            @csrf
                            <div class="flex gap-2">
                                <x-text-input name="comment" class="flex-1" placeholder="Add a comment..." required />
                                <x-primary-button>Post</x-primary-button>
                            </div>
                            <input type="file" name="files[]" multiple accept=".jpg,.jpeg,.png,.pdf,.doc,.docx,.mp4,.mov,.avi" class="block w-full text-xs">
                            @error('files')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
                        </form>
                    @endcan
                </div>
            </x-card>
        @empty
            <x-empty-state icon="file-text" title="No approval requests yet" />
        @endforelse
    </div>

    @can('approval_requests.create')
        <x-card>
            <h3 class="mb-4 text-sm font-semibold text-gray-500">Request Client Approval</h3>
            <form method="POST" action="{{ route('work-orders.approval-requests.store', $workOrder) }}" enctype="multipart/form-data" class="space-y-3">
                @csrf
                <div>
                    <x-input-label value="Title" />
                    <x-text-input name="title" class="mt-1 w-full" required />
                </div>
                <div>
                    <x-input-label value="Description" />
                    <x-rich-text-input name="description" class="mt-1" />
                </div>
                <div>
                    <x-input-label value="Attachments (images, documents, videos - multiple allowed)" />
                    <input type="file" name="files[]" multiple accept=".jpg,.jpeg,.png,.pdf,.doc,.docx,.mp4,.mov,.avi" class="mt-1 w-full text-sm">
                </div>
                <x-primary-button class="w-full justify-center">Send to Client</x-primary-button>
            </form>
        </x-card>
    @endcan
</div>
