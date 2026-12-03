<x-app-layout>
    <x-slot name="header">
        <x-page-header title="Login Activity" subtitle="Every login/logout across the ERP - who, when, how long, from where, and how it ended." />
    </x-slot>

    <x-card class="mb-4">
        <form method="GET" action="{{ route('admin.login-activities.index') }}" class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <x-select-input name="user_id" class="text-sm">
                <option value="">All Users</option>
                @foreach ($users as $user)
                    <option value="{{ $user->id }}" @selected(request('user_id') == $user->id)>{{ $user->name }}</option>
                @endforeach
            </x-select-input>
            <x-text-input type="date" name="from" class="text-sm" value="{{ request('from') }}" placeholder="From" />
            <x-text-input type="date" name="to" class="text-sm" value="{{ request('to') }}" placeholder="To" />
            <div class="flex items-center gap-2">
                <x-primary-button class="justify-center">Filter</x-primary-button>
                @if (request()->hasAny(['user_id', 'from', 'to']))
                    <x-link-button :href="route('admin.login-activities.index')" variant="secondary">Clear</x-link-button>
                @endif
            </div>
        </form>
    </x-card>

    <x-card :padded="false">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-100 text-sm dark:divide-gray-800">
                <thead class="bg-gray-50 dark:bg-gray-800/50">
                    <tr class="text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                        <th class="px-5 py-3">User</th>
                        <th class="px-5 py-3">Role</th>
                        <th class="px-5 py-3">Login</th>
                        <th class="px-5 py-3">Logout</th>
                        <th class="px-5 py-3">Duration</th>
                        <th class="px-5 py-3">IP Address</th>
                        <th class="px-5 py-3">Device / Browser</th>
                        <th class="px-5 py-3">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @forelse ($activities as $activity)
                        <tr>
                            <td class="px-5 py-3">{{ $activity->user_name }}@if (! $activity->user_id) <span class="text-xs text-gray-400">(deleted)</span>@endif</td>
                            <td class="px-5 py-3 text-gray-500">{{ $activity->role_name ?: '—' }}</td>
                            <td class="px-5 py-3 text-gray-600 dark:text-gray-300">{{ $activity->login_at->format('d M Y, h:i A') }}</td>
                            <td class="px-5 py-3 text-gray-600 dark:text-gray-300">{{ $activity->logout_at?->format('d M Y, h:i A') ?? '—' }}</td>
                            <td class="px-5 py-3 text-gray-500">{{ $activity->durationLabel() }}</td>
                            <td class="px-5 py-3 text-gray-500">{{ $activity->ip_address ?? '—' }}</td>
                            <td class="px-5 py-3 text-gray-500">{{ $activity->device ?? '—' }}</td>
                            <td class="px-5 py-3">
                                <x-badge :color="match ($activity->effectiveStatus()) { 'active' => 'emerald', 'interrupted' => 'amber', 'auto_logout_inactivity' => 'blue', default => 'gray' }">{{ $activity->effectiveStatusLabel() }}</x-badge>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-5 py-6 text-center text-gray-400">No login activity recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-card>

    <div class="mt-4">{{ $activities->links() }}</div>
</x-app-layout>
