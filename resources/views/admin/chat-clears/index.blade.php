<x-app-layout>
    <x-slot name="header">
        <x-page-header title="Cleared Chats" subtitle="Every Clear Chat across the ERP. Cleared messages and attachments are never deleted - review them here and restore them if needed." />
    </x-slot>

    <x-card class="mb-4">
        <form method="GET" action="{{ route('admin.chat-clears.index') }}" class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <x-select-input name="chat_type" class="text-sm">
                <option value="">All Chat Modules</option>
                @foreach ($chatTypes as $key => $label)
                    <option value="{{ $key }}" @selected($chatType === $key)>{{ $label }}</option>
                @endforeach
            </x-select-input>
            <x-select-input name="status" class="text-sm">
                <option value="">Any Status</option>
                <option value="cleared" @selected($status === 'cleared')>Still Cleared</option>
                <option value="restored" @selected($status === 'restored')>Restored</option>
            </x-select-input>
            <div class="flex items-center gap-2">
                <x-primary-button class="justify-center">Filter</x-primary-button>
                @if (request()->hasAny(['chat_type', 'status']))
                    <x-link-button :href="route('admin.chat-clears.index')" variant="secondary">Clear</x-link-button>
                @endif
            </div>
        </form>
    </x-card>

    <x-card :padded="false">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-100 text-sm dark:divide-gray-800">
                <thead class="bg-gray-50 dark:bg-gray-800/50">
                    <tr class="text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                        <th class="px-5 py-3">Cleared On</th>
                        <th class="px-5 py-3">Chat Module</th>
                        <th class="px-5 py-3">Chat</th>
                        <th class="px-5 py-3">Cleared By</th>
                        <th class="px-5 py-3">Messages</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @forelse ($clears as $clear)
                        <tr>
                            <td class="px-5 py-3 text-gray-600 dark:text-gray-300">{{ $clear->created_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</td>
                            <td class="px-5 py-3">{{ $clear->chatTypeLabel() }}</td>
                            <td class="px-5 py-3 text-gray-600 dark:text-gray-300">{{ $service->threadLabel($clear) }}</td>
                            <td class="px-5 py-3 text-gray-500">{{ $clear->clearedBy?->name ?? '—' }}</td>
                            <td class="px-5 py-3 text-gray-500">{{ $clear->message_count }}</td>
                            <td class="px-5 py-3">
                                @if ($clear->isRestored())
                                    <x-badge color="emerald">Restored</x-badge>
                                @else
                                    <x-badge color="amber">Cleared</x-badge>
                                @endif
                            </td>
                            <td class="px-5 py-3 text-right">
                                <a href="{{ route('admin.chat-clears.show', $clear) }}" class="text-xs font-medium text-indigo-600 hover:underline">View</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-5 py-6 text-center text-gray-400">No chats have been cleared.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-card>

    <div class="mt-4">{{ $clears->links() }}</div>
</x-app-layout>
