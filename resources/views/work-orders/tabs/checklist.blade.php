<div class="grid grid-cols-1 gap-6 lg:grid-cols-3" x-data="{ open: null, editItem: null }">
    <div class="space-y-4 lg:col-span-2">
        @forelse ($workOrder->dailyChecklists as $checklist)
            <x-card>
                <div class="mb-3 flex items-center justify-between">
                    <div>
                        <p class="text-sm font-semibold text-gray-700 dark:text-gray-300">{{ $checklist->title ?? 'Daily Work' }}</p>
                        <p class="text-xs text-gray-400">{{ $checklist->date->format('d M Y') }} · {{ $checklist->executiveTeam?->name ?? '—' }}</p>
                    </div>
                    <div class="flex items-center gap-2">
                        @php
                            $total = $checklist->checklistItems->count();
                            $done = $checklist->checklistItems->where('is_done', true)->count();
                        @endphp
                        @if ($total)
                            <span class="text-xs font-medium text-gray-500">{{ $done }}/{{ $total }} done</span>
                        @endif
                        @canany(['daily_checklist.edit', 'daily_checklist.delete'])
                            @can('daily_checklist.edit')
                                <button type="button" @click="open === '{{ $checklist->id }}' ? open = null : open = '{{ $checklist->id }}'" class="text-xs font-medium text-indigo-600 hover:underline">Edit</button>
                            @endcan
                            @can('daily_checklist.delete')
                                <form method="POST" action="{{ route('work-orders.checklists.destroy', [$workOrder, $checklist]) }}" onsubmit="return confirm('Remove this daily work entry and all its items?')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="text-xs font-medium text-rose-600 hover:underline">Delete</button>
                                </form>
                            @endcan
                        @endcanany
                    </div>
                </div>
                @can('daily_checklist.edit')
                    @php $activeTeams = $workOrder->executiveTeams->whereNull('unassigned_at'); @endphp
                    <form method="POST" action="{{ route('work-orders.checklists.update', [$workOrder, $checklist]) }}" x-show="open === '{{ $checklist->id }}'" x-cloak class="mb-3 grid grid-cols-2 gap-2 rounded-lg border border-gray-100 p-2.5 dark:border-gray-800">
                        @csrf
                        @method('PUT')
                        @if ($activeTeams->isNotEmpty())
                            <x-select-input name="executive_team_id" class="text-xs">
                                @foreach ($activeTeams as $assignment)
                                    <option value="{{ $assignment->executive_team_id }}" @selected($assignment->executive_team_id === $checklist->executive_team_id)>{{ $assignment->executiveTeam?->name ?? '—' }}</option>
                                @endforeach
                            </x-select-input>
                        @endif
                        <x-text-input type="date" name="date" value="{{ $checklist->date->format('Y-m-d') }}" class="text-xs" required />
                        <div class="col-span-2" x-data="{ text: @js($checklist->title) }">
                            <x-text-input name="title" x-model="text" class="w-full text-xs" required />
                            <x-char-counter for="text" :max="\App\Models\DailyChecklist::TITLE_MAX" />
                        </div>
                        <button class="col-span-2 rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">Save</button>
                    </form>
                @endif
                <ul class="space-y-2 text-sm">
                    @forelse ($checklist->checklistItems as $item)
                        <li class="rounded-lg border border-gray-100 p-2.5 dark:border-gray-800">
                            @can('daily_checklist.edit')
                                <form method="POST" action="{{ route('work-orders.checklist-items.update', [$workOrder, $item]) }}" x-show="editItem === {{ $item->id }}" x-cloak class="mb-2 flex flex-wrap items-center gap-2 rounded-lg border border-gray-100 p-2 dark:border-gray-800">
                                    @csrf
                                    @method('PUT')
                                    <div class="w-full" x-data="{ text: @js($item->description) }">
                                        <textarea name="description" x-model="text" rows="2" required class="block w-full rounded-lg border-gray-300 text-xs focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-800"></textarea>
                                        <x-char-counter for="text" :max="\App\Models\DailyChecklistItem::DESCRIPTION_MAX" />
                                    </div>
                                    <label class="flex items-center gap-1.5 text-xs text-gray-500">
                                        <input type="checkbox" name="upload_required" value="1" @checked($item->upload_required) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                        Compulsory Upload
                                    </label>
                                    <button class="rounded-lg bg-indigo-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-indigo-500">Save</button>
                                    <button type="button" @click="editItem = null" class="text-xs font-medium text-gray-500 hover:underline">Cancel</button>
                                </form>
                            @endcan
                            @if ($item->is_done)
                                <div class="flex items-center gap-2 text-gray-600 dark:text-gray-300" x-show="editItem !== {{ $item->id }}">
                                    <x-icon name="check-circle" class="h-4 w-4 shrink-0 text-emerald-500" />
                                    <span class="flex-1 whitespace-pre-line break-words line-through decoration-gray-300">{{ $item->description }}</span>
                                    <span class="rounded-full px-2 py-0.5 text-[11px] font-medium {{ $item->upload_required ? 'bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-400' : 'bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400' }}">{{ $item->upload_required ? 'Compulsory Upload' : 'Optional Upload' }}</span>
                                    @can('daily_checklist.edit')
                                        <button type="button" @click="editItem = {{ $item->id }}" class="text-xs font-medium text-indigo-600 hover:underline">Edit</button>
                                    @endcan
                                    @can('daily_checklist.delete')
                                        <form method="POST" action="{{ route('work-orders.checklist-items.destroy', [$workOrder, $item]) }}" onsubmit="return confirm('Remove this checklist item?')">
                                            @csrf
                                            @method('DELETE')
                                            <button class="text-xs font-medium text-rose-600 hover:underline">Delete</button>
                                        </form>
                                    @endif
                                </div>
                                <p class="mt-1 text-xs text-gray-400" x-show="editItem !== {{ $item->id }}">Done by {{ $item->doneBy?->name ?? '—' }} · {{ $item->done_at?->diffForHumans() }}</p>
                                @if ($item->getFirstMedia('proof'))
                                    @php $proof = $item->getFirstMedia('proof'); @endphp
                                    <a href="{{ $proof->getUrl() }}" target="_blank" class="mt-2 flex items-center gap-2 rounded-lg border border-gray-100 p-1.5 hover:border-indigo-300 dark:border-gray-800">
                                        @if (str_starts_with($proof->mime_type, 'image'))
                                            <img src="{{ $proof->getUrl() }}" class="h-12 w-12 shrink-0 rounded object-cover">
                                        @elseif (str_starts_with($proof->mime_type, 'video'))
                                            <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded bg-gray-100 dark:bg-gray-800"><x-icon name="video" class="h-5 w-5 text-gray-400" /></div>
                                        @else
                                            <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded bg-gray-100 dark:bg-gray-800"><x-icon name="file-text" class="h-5 w-5 text-gray-400" /></div>
                                        @endif
                                        <span class="text-xs font-medium text-indigo-600">View Proof</span>
                                    </a>
                                    @can('daily_checklist.delete')
                                        <form method="POST" action="{{ route('work-orders.checklist-items.proof.destroy', [$workOrder, $item]) }}" onsubmit="return confirm('Remove this proof? The item will go back to pending.')" class="mt-1">
                                            @csrf
                                            @method('DELETE')
                                            <button class="text-xs font-medium text-rose-600 hover:underline">Remove Proof</button>
                                        </form>
                                    @endif
                                @endif
                            @else
                                <div class="flex items-center gap-2 text-gray-700 dark:text-gray-300" x-show="editItem !== {{ $item->id }}">
                                    <x-icon name="clock" class="h-4 w-4 shrink-0 text-amber-500" />
                                    <span class="flex-1 whitespace-pre-line break-words">{{ $item->description }}</span>
                                    <span class="rounded-full px-2 py-0.5 text-[11px] font-medium {{ $item->upload_required ? 'bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-400' : 'bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400' }}">{{ $item->upload_required ? 'Compulsory Upload' : 'Optional Upload' }}</span>
                                    @can('daily_checklist.edit')
                                        <button type="button" @click="editItem = {{ $item->id }}" class="text-xs font-medium text-indigo-600 hover:underline">Edit</button>
                                    @endcan
                                    @can('daily_checklist.delete')
                                        <form method="POST" action="{{ route('work-orders.checklist-items.destroy', [$workOrder, $item]) }}" onsubmit="return confirm('Remove this checklist item?')">
                                            @csrf
                                            @method('DELETE')
                                            <button class="text-xs font-medium text-rose-600 hover:underline">Delete</button>
                                        </form>
                                    @endif
                                </div>
                                @can('daily_checklist.edit')
                                    <form method="POST" action="{{ route('work-orders.checklist-items.done', [$workOrder, $item]) }}" enctype="multipart/form-data" class="mt-2 flex flex-wrap items-center gap-2" x-show="editItem !== {{ $item->id }}">
                                        @csrf
                                        <label class="flex items-center gap-1.5 text-xs text-gray-500">
                                            <input type="checkbox" required class="rounded border-gray-300 text-emerald-600 focus:ring-emerald-500"> Work done
                                        </label>
                                        <input type="file" name="proof" accept="image/*,video/*" @if ($item->upload_required) required @endif class="flex-1 text-xs">
                                        <button class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-500">Mark Done</button>
                                    </form>
                                @endcan
                            @endif
                        </li>
                    @empty
                        <li class="text-sm text-gray-400">No checklist items.</li>
                    @endforelse
                </ul>
            </x-card>
        @empty
            <x-empty-state icon="clipboard" title="No daily work entries yet" />
        @endforelse
    </div>

    @can('daily_checklist.create')
        @php $activeTeams = $workOrder->executiveTeams->whereNull('unassigned_at'); @endphp
        @php
            $maxItems = \App\Models\DailyChecklist::MAX_ITEMS;
            // After a validation error, bring back what was typed. Bulk
            // paste below takes one point per line and drops leading
            // bullets/numbering (-, *, 1., 2) ...).
            $initialItems = collect(old('items', [['description' => '', 'upload_required' => '1']]))
                ->map(fn ($item) => ['description' => (string) ($item['description'] ?? ''), 'upload_required' => ! empty($item['upload_required'])])
                ->values();
        @endphp
        <x-card x-data="{
            items: {{ \Illuminate\Support\Js::from($initialItems) }},
            maxItems: {{ $maxItems }},
            bulk: '',
            bulkNote: '',
            addItem() { if (this.items.length < this.maxItems) this.items.push({ description: '', upload_required: true }) },
            addBulk() {
                const lines = this.bulk.split(/\r?\n/).map(l => l.replace(/^\s*(?:[-*\u2022]|\d+[.)])\s*/, '').trim()).filter(l => l !== '');
                if (lines.length === 0) return;
                this.items = this.items.filter(i => i.description.trim() !== '');
                const room = this.maxItems - this.items.length;
                lines.slice(0, room).forEach(l => this.items.push({ description: l, upload_required: true }));
                if (this.items.length === 0) this.items.push({ description: '', upload_required: true });
                this.bulkNote = lines.length > room
                    ? `Added ${Math.max(room, 0)} of ${lines.length} points - only ${this.maxItems} points can be added at a time.`
                    : `Added ${lines.length} point${lines.length === 1 ? '' : 's'}.`;
                this.bulk = '';
            },
        }">
            <h3 class="mb-4 text-sm font-semibold text-gray-500">Add Daily Work</h3>
            <form method="POST" action="{{ route('work-orders.checklists.store', $workOrder) }}" class="space-y-3">
                @csrf
                @if ($activeTeams->isNotEmpty())
                    <x-select-input name="executive_team_id" class="w-full" required>
                        @foreach ($activeTeams as $assignment)
                            <option value="{{ $assignment->executive_team_id }}">{{ $assignment->executiveTeam?->name ?? '—' }}</option>
                        @endforeach
                    </x-select-input>
                @elseif ($workOrder->execution_way === 'way_2')
                    <p class="rounded-lg bg-gray-50 px-3 py-2 text-xs text-gray-500 dark:bg-gray-800/50">Executed via Sub-Contractor — no in-house team required.</p>
                @endif
                <x-text-input type="date" name="date" value="{{ now()->toDateString() }}" class="w-full" required />
                <div x-data="{ text: @js(old('title', '')) }">
                    <x-text-input name="title" x-model="text" class="w-full" placeholder="Daily work (e.g. Plastering - Ground floor)" required />
                    <x-char-counter for="text" :max="\App\Models\DailyChecklist::TITLE_MAX" />
                </div>

                <div>
                    <x-input-label value="Checklist Items" />
                    <p class="mb-2 text-xs text-gray-400">Mark each item Compulsory (a photo/video is required to mark it done) or leave it Optional. Up to {{ $maxItems }} points at a time.</p>
                    <details class="mb-3 rounded-lg border border-dashed border-gray-200 p-2 dark:border-gray-700">
                        <summary class="cursor-pointer text-xs font-medium text-indigo-600">Paste many points at once</summary>
                        <textarea x-model="bulk" rows="5" placeholder="One checklist point per line" class="mt-2 block w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-800" data-bulk-input></textarea>
                        <div class="mt-2 flex items-center justify-between gap-2">
                            <span class="text-xs text-gray-400" x-text="bulkNote"></span>
                            <button type="button" @click="addBulk()" class="rounded-lg bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-100 dark:bg-indigo-500/10 dark:text-indigo-300">Add These Points</button>
                        </div>
                    </details>
                    <div class="space-y-2">
                        <template x-for="(item, index) in items" :key="index">
                            <div class="flex items-start gap-2">
                                <span class="mt-2 w-5 shrink-0 text-right text-xs text-gray-400" x-text="`${index + 1}.`"></span>
                                <div class="min-w-0 flex-1">
                                    <textarea :name="`items[${index}][description]`" x-model="item.description" rows="2" placeholder="Checklist item" required class="block w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-800"></textarea>
                                    <x-char-counter for="item.description" :max="\App\Models\DailyChecklistItem::DESCRIPTION_MAX" />
                                    <div class="mt-1 flex items-center justify-between">
                                        <label class="flex items-center gap-1.5 text-xs text-gray-500">
                                            <input type="checkbox" :name="`items[${index}][upload_required]`" value="1" x-model="item.upload_required" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                            Compulsory
                                        </label>
                                        <button type="button" @click="items.length > 1 && items.splice(index, 1)" x-show="items.length > 1" class="text-xs font-medium text-rose-600 hover:underline">Remove</button>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                    <div class="mt-2 flex items-center justify-between">
                        <button type="button" @click="addItem()" x-show="items.length < maxItems" class="text-xs font-medium text-indigo-600 hover:underline">+ Add Item</button>
                        <span class="text-xs" :class="items.length >= maxItems ? 'font-medium text-amber-600' : 'text-gray-400'" x-text="`${items.length} / ${maxItems} points`"></span>
                    </div>
                </div>

                <x-primary-button class="w-full justify-center">Save Daily Work</x-primary-button>
            </form>
        </x-card>
    @endcan
</div>
