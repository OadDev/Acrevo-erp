<x-app-layout>
    <x-slot name="header">
        <x-page-header title="WFH - Individual Users" subtitle="Enable Work From Home for one employee for a set number of days, without enabling it for their whole role.">
            <x-slot name="actions">
                @can('system_settings.manage')
                    <x-link-button :href="route('admin.settings.wfh-auto-logout.edit')" variant="secondary">Role-wise WFH Settings</x-link-button>
                @endcan
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
        <x-card class="lg:col-span-1">
            <h3 class="mb-4 text-sm font-semibold text-gray-500">Enable WFH for a User</h3>
            <form method="POST" action="{{ route('admin.wfh-users.store') }}" class="space-y-4" x-data="{ start: @js(old('start_date', $today)), days: @js((int) old('days', 1)) }">
                @csrf
                <div>
                    <x-input-label for="user_id" value="Employee / User" />
                    <x-select-input id="user_id" name="user_id" class="mt-1 block w-full" required>
                        <option value="">Select a user…</option>
                        @foreach ($users as $candidate)
                            <option value="{{ $candidate->id }}" @selected(old('user_id', request('user_id')) == $candidate->id)>{{ $candidate->name }} ({{ $candidate->email }})</option>
                        @endforeach
                    </x-select-input>
                    <x-input-error :messages="$errors->get('user_id')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="start_date" value="Start Date" />
                    <x-text-input id="start_date" type="date" name="start_date" class="mt-1 block w-full" x-model="start" required />
                    <x-input-error :messages="$errors->get('start_date')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="days" value="Permitted Duration" />
                    <div class="mt-1 flex flex-wrap gap-1.5">
                        @foreach ([1, 2, 3, 5, 7, 15, 30] as $preset)
                            <button type="button" @click="days = {{ $preset }}" :class="days === {{ $preset }} ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300'" class="rounded-full px-2.5 py-1 text-xs font-medium">{{ $preset }} {{ $preset === 1 ? 'day' : 'days' }}</button>
                        @endforeach
                    </div>
                    <div class="mt-2 flex items-center gap-2">
                        <x-text-input id="days" type="number" min="1" max="{{ $maxDays }}" name="days" class="block w-24" x-model.number="days" required />
                        <span class="text-sm text-gray-500">day(s)</span>
                    </div>
                    <p class="mt-1 text-xs text-gray-400" x-show="start && days > 0" x-text="(() => { const d = new Date(start + 'T00:00:00'); d.setDate(d.getDate() + days - 1); return 'WFH until ' + d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }) + ' (inclusive)'; })()"></p>
                    <x-input-error :messages="$errors->get('days')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="remarks" value="Remarks (optional)" />
                    <x-textarea-input id="remarks" name="remarks" rows="2" class="mt-1 block w-full">{{ old('remarks') }}</x-textarea-input>
                </div>
                <div class="flex justify-end">
                    <x-primary-button>Enable WFH</x-primary-button>
                </div>
            </form>
            <p class="mt-4 border-t border-gray-100 pt-3 text-xs text-gray-400 dark:border-gray-800">
                WFH users get the WFH auto-logout on inactivity. It switches off automatically after the last permitted day.
                @if ($extraRoles)
                    Role-wise WFH is currently on for: {{ implode(', ', $extraRoles) }}.
                @endif
            </p>
        </x-card>

        <div class="lg:col-span-2">
            <x-card class="mb-4">
                <form method="GET" action="{{ route('admin.wfh-users.index') }}" class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    <x-select-input name="user_id" class="text-sm">
                        <option value="">All Users</option>
                        @foreach ($users as $candidate)
                            <option value="{{ $candidate->id }}" @selected(request('user_id') == $candidate->id)>{{ $candidate->name }}</option>
                        @endforeach
                    </x-select-input>
                    <x-select-input name="status" class="text-sm">
                        <option value="">Any Status</option>
                        @foreach (['active', 'upcoming', 'expired', 'revoked'] as $option)
                            <option value="{{ $option }}" @selected($status === $option)>{{ ucfirst($option) }}</option>
                        @endforeach
                    </x-select-input>
                    <div class="flex items-center gap-2">
                        <x-primary-button class="justify-center">Filter</x-primary-button>
                        @if (request()->hasAny(['user_id', 'status']))
                            <x-link-button :href="route('admin.wfh-users.index')" variant="secondary">Clear</x-link-button>
                        @endif
                    </div>
                </form>
            </x-card>

            <x-card :padded="false">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-100 text-sm dark:divide-gray-800">
                        <thead class="bg-gray-50 dark:bg-gray-800/50">
                            <tr class="text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                <th class="px-4 py-3">User</th>
                                <th class="px-4 py-3">From</th>
                                <th class="px-4 py-3">To</th>
                                <th class="px-4 py-3">Days</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3">Granted By</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @forelse ($grants as $grant)
                                <tr>
                                    <td class="px-4 py-3">
                                        <div class="font-medium text-gray-800 dark:text-gray-200">{{ $grant->user?->name ?? '—' }}</div>
                                        <div class="text-xs text-gray-400">{{ $grant->user?->roles->pluck('name')->join(', ') }}</div>
                                        @if ($grant->remarks)
                                            <div class="text-xs text-gray-500">{{ $grant->remarks }}</div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $grant->start_date->format('d M Y') }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $grant->end_date->format('d M Y') }}</td>
                                    <td class="px-4 py-3 text-gray-500">{{ $grant->days }}</td>
                                    <td class="px-4 py-3">
                                        <x-badge :color="match ($grant->status()) { 'active' => 'emerald', 'upcoming' => 'blue', 'revoked' => 'rose', default => 'gray' }">{{ $grant->statusLabel() }}</x-badge>
                                        @if ($grant->revoked_at)
                                            <div class="mt-0.5 text-[11px] text-gray-400">by {{ $grant->revokedBy?->name ?? '—' }}</div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-gray-500">{{ $grant->grantedBy?->name ?? '—' }}</td>
                                    <td class="px-4 py-3 text-right">
                                        @if (in_array($grant->status(), ['active', 'upcoming'], true))
                                            <form method="POST" action="{{ route('admin.wfh-users.revoke', $grant) }}" onsubmit="return confirm('Revoke WFH for {{ addslashes($grant->user?->name) }}?')">
                                                @csrf
                                                <button class="text-xs font-medium text-rose-600 hover:underline">Revoke</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="px-4 py-6 text-center text-gray-400">No individual WFH has been enabled yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-card>
            <div class="mt-4">{{ $grants->links() }}</div>
        </div>
    </div>
</x-app-layout>
