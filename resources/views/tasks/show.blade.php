@php
    $me = auth()->id();
    $isAssignee = $task->assigned_to === $me;
    $isVerifier = in_array($me, [$task->verifier_id, $task->assigned_by], true);
    $isAdmin = auth()->user()->hasRole('Admin');
    $canManageProgress = auth()->user()->can('tasks.progress_manage') && $task->status !== 'verified';
    $fmt = fn ($dt) => $dt?->timezone('Asia/Kolkata')->format('d M Y, h:i A');
@endphp

<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="$task->title" :subtitle="$task->schedule ? 'Calendar Task &middot; '.Str::title($task->schedule->frequency) : 'Common Task'">
            <x-slot name="actions">
                @if ($task->isOverdue())
                    <x-badge status="overdue" />
                @else
                    <x-badge :status="$task->status" />
                @endif
                <span class="rounded-full bg-indigo-50 px-2.5 py-0.5 text-xs font-medium text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300">{{ $task->progressLabel() }} &middot; {{ (int) $task->progress_percent }}%</span>
                @if ($isVerifier || $isAdmin)
                    @if (! $task->schedule)
                        <a href="{{ route('tasks.edit', $task) }}" class="rounded-lg border border-gray-200 px-4 py-2 text-sm font-semibold text-gray-600 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">Edit</a>
                    @endif
                    <form method="POST" action="{{ route('tasks.destroy', $task) }}" onsubmit="return confirm('Remove this task? This cannot be undone.')">
                        @csrf
                        @method('DELETE')
                        <button class="rounded-lg border border-rose-200 px-4 py-2 text-sm font-semibold text-rose-600 hover:bg-rose-50 dark:border-rose-500/30 dark:hover:bg-rose-500/10">Remove</button>
                    </form>
                @endif
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-card>
                <h3 class="mb-4 text-sm font-semibold text-gray-500">Task Details</h3>
                <dl class="space-y-3 text-sm">
                    <div><dt class="text-gray-400">Description</dt><dd class="text-gray-800 dark:text-gray-200">{{ $task->description ?: '—' }}</dd></div>
                    <div class="grid grid-cols-2 gap-4">
                        <div><dt class="text-gray-400">Assigned By</dt><dd class="text-gray-800 dark:text-gray-200">{{ $task->assignedBy?->name ?? 'System (Calendar)' }}</dd></div>
                        <div><dt class="text-gray-400">Assign To</dt><dd class="text-gray-800 dark:text-gray-200">{{ $task->assignedTo?->name }}</dd></div>
                        <div><dt class="text-gray-400">Assigned Date</dt><dd class="text-gray-800 dark:text-gray-200">{{ $task->created_at->timezone('Asia/Kolkata')->format('d M Y') }}</dd></div>
                        <div><dt class="text-gray-400">Due Date</dt><dd class="{{ $task->isOverdue() ? 'font-semibold text-rose-600' : 'text-gray-800 dark:text-gray-200' }}">{{ $task->due_date->format('d M Y') }}</dd></div>
                        <div><dt class="text-gray-400">Verifier</dt><dd class="text-gray-800 dark:text-gray-200">{{ $task->verifier?->name ?? '—' }}</dd></div>
                    </div>
                </dl>

                @if ($task->getMedia('attachments')->isNotEmpty())
                    <div class="mt-4 border-t border-gray-100 pt-3 dark:border-gray-800">
                        <p class="mb-2 text-sm font-medium text-gray-500">Attachments from {{ $task->assignedBy?->name ?? 'Assigner' }}</p>
                        <div class="grid grid-cols-3 gap-2 sm:grid-cols-4">
                            @foreach ($task->getMedia('attachments') as $item)
                                <a href="{{ $item->getUrl() }}" target="_blank" class="block aspect-square overflow-hidden rounded-lg bg-gray-100 dark:bg-gray-800">
                                    @if (str_starts_with($item->mime_type, 'image'))
                                        <img src="{{ $item->getUrl() }}" class="h-full w-full object-cover">
                                    @else
                                        <div class="flex h-full w-full flex-col items-center justify-center gap-1 p-2 text-center">
                                            <x-icon name="file-text" class="h-6 w-6 text-gray-400" />
                                            <span class="w-full truncate text-[10px] text-gray-500">{{ $item->file_name }}</span>
                                        </div>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
            </x-card>

            <x-card>
                <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
                    <h3 class="text-sm font-semibold text-gray-500">Progress</h3>
                    <div class="w-56">@include('tasks.partials.progress-bar', ['task' => $task])</div>
                </div>
                <dl class="grid grid-cols-2 gap-4 text-sm sm:grid-cols-3">
                    <div><dt class="text-gray-400">Initiated</dt><dd class="text-gray-800 dark:text-gray-200">{{ $fmt($task->initiated_at) ?? 'Not initiated yet' }}</dd></div>
                    <div><dt class="text-gray-400">Last Updated</dt><dd class="text-gray-800 dark:text-gray-200">{{ $fmt($task->progress_updated_at) ?? '—' }}</dd></div>
                    <div><dt class="text-gray-400">Updates</dt><dd class="text-gray-800 dark:text-gray-200">{{ $task->progressUpdates->count() }}</dd></div>
                </dl>

                <h4 class="mt-5 mb-2 text-xs font-semibold uppercase tracking-wide text-gray-400">Date-wise Progress History</h4>
                @forelse ($task->progressUpdates as $update)
                    <div class="relative border-l-2 border-gray-100 pb-4 pl-4 last:pb-0 dark:border-gray-800" x-data="{ editing: false }" data-progress-update>
                        <span class="absolute -left-[5px] top-1.5 h-2 w-2 rounded-full {{ $update->status === 'completed' ? 'bg-emerald-500' : ($update->status === 'on_hold' ? 'bg-amber-500' : 'bg-indigo-500') }}"></span>
                        <div class="flex flex-wrap items-center gap-x-2 text-sm">
                            <span class="font-semibold text-gray-800 dark:text-gray-200">{{ $update->created_at->timezone('Asia/Kolkata')->format('d M Y') }}</span>
                            <span class="text-xs text-gray-400">{{ $update->created_at->timezone('Asia/Kolkata')->format('h:i A') }}</span>
                            <span class="text-gray-300">&middot;</span>
                            <span class="font-medium">{{ \App\Models\Task::PROGRESS_STATUSES[$update->status] ?? $update->status }} &ndash; {{ $update->percent }}%</span>
                            <span class="text-xs text-gray-400">by {{ $update->user?->name ?? '—' }}</span>
                        </div>
                        @if ($update->remarks)
                            <p class="mt-1 whitespace-pre-line text-sm text-gray-600 dark:text-gray-300">{{ $update->remarks }}</p>
                        @endif
                        @if ($update->getMedia('evidence')->isNotEmpty())
                            <div class="mt-2 flex flex-wrap gap-2">
                                @foreach ($update->getMedia('evidence') as $item)
                                    <a href="{{ $item->getUrl() }}" target="_blank" class="block h-16 w-16 overflow-hidden rounded-lg bg-gray-100 dark:bg-gray-800" title="{{ $item->file_name }}">
                                        @if (str_starts_with($item->mime_type, 'image'))
                                            <img src="{{ $item->getUrl() }}" class="h-full w-full object-cover">
                                        @else
                                            <div class="flex h-full w-full flex-col items-center justify-center p-1 text-center"><x-icon name="file-text" class="h-5 w-5 text-gray-400" /><span class="w-full truncate text-[9px] text-gray-500">{{ $item->file_name }}</span></div>
                                        @endif
                                    </a>
                                @endforeach
                            </div>
                        @endif
                        @if ($update->edited_at)
                            <p class="mt-1 text-[11px] italic text-gray-400">Corrected by {{ $update->editedBy?->name ?? '—' }} on {{ $fmt($update->edited_at) }}</p>
                        @endif
                        @if ($canManageProgress)
                            <div class="mt-1 flex gap-3 text-xs">
                                <button type="button" @click="editing = ! editing" class="font-medium text-indigo-600 hover:underline">Correct</button>
                                <form method="POST" action="{{ route('tasks.progress.destroy', [$task, $update]) }}" onsubmit="return confirm('Remove this progress record? The task will follow the previous update.')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="font-medium text-rose-600 hover:underline">Remove</button>
                                </form>
                            </div>
                            <form method="POST" action="{{ route('tasks.progress.update', [$task, $update]) }}" x-show="editing" x-cloak class="mt-2 flex flex-wrap items-center gap-2 rounded-lg bg-gray-50 p-2 dark:bg-gray-800/50">
                                @csrf
                                @method('PUT')
                                <input type="number" name="percent" min="0" max="100" value="{{ $update->percent }}" class="w-20 rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-800" required> <span class="text-xs text-gray-400">%</span>
                                <input type="text" name="remarks" value="{{ $update->remarks }}" maxlength="2000" class="min-w-0 flex-1 rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-800">
                                <button class="rounded-lg bg-indigo-600 px-3 py-1 text-xs font-semibold text-white hover:bg-indigo-500">Save</button>
                            </form>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-gray-400">No progress recorded yet{{ $task->acceptsProgress() ? ' - the task has not been initiated.' : '.' }}</p>
                @endforelse
            </x-card>

            @if ($task->parentTask)
                <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-2.5 text-sm text-amber-700 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
                    This is a retask of <a href="{{ route('tasks.show', $task->parentTask) }}" class="underline">{{ $task->parentTask->title }}</a>{{ $task->retask_note ? ' — '.$task->retask_note : '' }}.
                </div>
            @endif

            @if ($task->status === 'submitted' || $task->status === 'verified')
                <x-card>
                    <h3 class="mb-3 text-sm font-semibold text-gray-500">Completion Details</h3>
                    <p class="text-sm text-gray-700 dark:text-gray-300">{{ $task->completion_notes }}</p>
                    <p class="mt-1 text-xs text-gray-400">Submitted {{ $task->completed_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</p>

                    @if ($task->getMedia('proof')->isNotEmpty())
                        <div class="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-4">
                            @foreach ($task->getMedia('proof') as $item)
                                <a href="{{ $item->getUrl() }}" target="_blank" class="block aspect-square overflow-hidden rounded-lg bg-gray-100 dark:bg-gray-800">
                                    @if (str_starts_with($item->mime_type, 'image'))
                                        <img src="{{ $item->getUrl() }}" class="h-full w-full object-cover">
                                    @else
                                        <div class="flex h-full w-full items-center justify-center"><x-icon name="file-text" class="h-6 w-6 text-gray-400" /></div>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    @endif

                    @if ($task->status === 'verified')
                        <div class="mt-3 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300">
                            Verified by {{ $task->verifiedBy?->name }} on {{ $task->verified_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}.
                        </div>
                    @endif
                </x-card>
            @endif

            @if ($task->delay_reason)
                <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-2.5 text-sm text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300">
                    <span class="font-semibold">Delay reason</span> (reported {{ $task->delay_reported_at?->timezone('Asia/Kolkata')->format('d M Y') }}): {{ $task->delay_reason }}
                </div>
            @endif

            @if ($task->retasks->isNotEmpty())
                <x-card>
                    <h3 class="mb-3 text-sm font-semibold text-gray-500">Retasked History</h3>
                    @foreach ($task->retasks as $retask)
                        <a href="{{ route('tasks.show', $retask) }}" class="flex items-center justify-between border-b border-gray-100 py-2 text-sm last:border-0 hover:text-indigo-600 dark:border-gray-800">
                            <span>Reassigned to {{ $retask->assignedTo?->name }} &middot; due {{ $retask->due_date->format('d M Y') }}</span>
                            <x-badge :status="$retask->status" />
                        </a>
                    @endforeach
                </x-card>
            @endif
        </div>

        <div class="space-y-6">
            @if ($isAssignee && in_array($task->status, ['pending'], true))
                <x-card x-data="{ percent: {{ (int) $task->progress_percent }}, onHold: false }">
                    <h3 class="mb-1 text-sm font-semibold text-gray-500">Update Progress</h3>
                    <p class="mb-3 text-xs text-gray-400">Post today's progress. Every update is saved with its date and time and earlier updates are kept. The task is marked Completed only when progress reaches 100%.</p>
                    <form method="POST" action="{{ route('tasks.progress.store', $task) }}" enctype="multipart/form-data" class="space-y-3">
                        @csrf
                        <div>
                            <div class="flex items-center justify-between">
                                <x-input-label value="Progress" />
                                <span class="text-lg font-semibold" :class="percent >= 100 ? 'text-emerald-600' : 'text-indigo-600'" x-text="`${percent}%`">{{ (int) $task->progress_percent }}%</span>
                            </div>
                            <input type="range" min="{{ auth()->user()->can('tasks.progress_manage') ? 0 : (int) $task->progress_percent }}" max="100" step="5" x-model.number="percent" class="mt-2 w-full accent-indigo-600">
                            <input type="number" name="percent" min="0" max="100" x-model.number="percent" class="mt-2 w-24 rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-800" required>
                        </div>
                        <label class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-300" x-show="percent < 100">
                            <input type="checkbox" name="on_hold" value="1" x-model="onHold" class="rounded border-gray-300 text-amber-600 focus:ring-amber-500">
                            Put on hold
                        </label>
                        <x-textarea-input name="remarks" rows="3" class="w-full" placeholder="Today's progress remarks (what was done, what's next)" x-bind:required="onHold"></x-textarea-input>
                        <div>
                            <x-input-label value="Evidence - photos/documents (optional, multiple allowed)" />
                            <input type="file" name="evidence[]" multiple class="mt-1 w-full text-sm">
                        </div>
                        <p x-show="percent >= 100" x-cloak class="rounded-lg bg-emerald-50 px-3 py-2 text-xs text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300">At 100% the task is marked Completed and sent to {{ $task->verifier?->name ?? 'the verifier' }} for verification.</p>
                        <x-primary-button class="w-full justify-center" x-text="percent >= 100 ? 'Submit 100% - Mark Completed' : (onHold ? 'Put On Hold' : 'Save Progress Update')">Save Progress Update</x-primary-button>
                    </form>
                </x-card>

                @if ($task->isOverdue())
                    <x-card>
                        <h3 class="mb-3 text-sm font-semibold text-rose-600">Report Delay</h3>
                        <form method="POST" action="{{ route('tasks.delay', $task) }}" class="space-y-3">
                            @csrf
                            <x-textarea-input name="delay_reason" rows="2" class="w-full" placeholder="Why is this task delayed?" required>{{ $task->delay_reason }}</x-textarea-input>
                            <button class="w-full rounded-lg border border-rose-200 px-4 py-2 text-sm font-semibold text-rose-600 hover:bg-rose-50 dark:border-rose-500/30 dark:hover:bg-rose-500/10">Submit Delay Reason</button>
                        </form>
                    </x-card>
                @endif
            @endif

            @if (($isVerifier || $isAdmin) && $task->status === 'submitted')
                <x-card>
                    <h3 class="mb-3 text-sm font-semibold text-gray-500">Verify Submission</h3>
                    <form method="POST" action="{{ route('tasks.verify', $task) }}" class="mb-4">
                        @csrf
                        <x-primary-button class="w-full justify-center">Mark Completed (Verified)</x-primary-button>
                    </form>

                    <details>
                        <summary class="cursor-pointer text-xs font-medium text-rose-600">Not satisfactory — Retask</summary>
                        <form method="POST" action="{{ route('tasks.retask', $task) }}" class="mt-2 space-y-2">
                            @csrf
                            <x-select-input name="assigned_to" class="w-full text-sm" required>
                                @foreach (\App\Models\User::where('is_active', true)->whereDoesntHave('roles', fn ($q) => $q->where('name', 'Client'))->orderBy('name')->get() as $user)
                                    <option value="{{ $user->id }}" @selected($user->id === $task->assigned_to)>{{ $user->name }}</option>
                                @endforeach
                            </x-select-input>
                            <x-text-input type="date" name="due_date" class="w-full text-sm" value="{{ now()->addDay()->format('Y-m-d') }}" required />
                            <x-textarea-input name="retask_note" rows="2" class="w-full text-sm" placeholder="What needs to be corrected?" required></x-textarea-input>
                            <button class="w-full rounded-lg bg-rose-600 px-3 py-2 text-sm font-semibold text-white hover:bg-rose-500">Retask</button>
                        </form>
                    </details>
                </x-card>
            @endif
        </div>
    </div>

    <div class="mt-6">
        <x-discussion-card :conversation="$discussion" />
    </div>
</x-app-layout>
