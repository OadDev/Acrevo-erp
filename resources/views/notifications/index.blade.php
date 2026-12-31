@php
    $categoryStyles = [
        'task' => ['Task', 'bg-violet-50 text-violet-700 dark:bg-violet-500/10 dark:text-violet-300', 'clipboard-check'],
        'chat' => ['Chat', 'bg-sky-50 text-sky-700 dark:bg-sky-500/10 dark:text-sky-300', 'message-circle'],
        'work_order' => ['Work Order', 'bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-300', 'hard-hat'],
    ];
@endphp
<x-app-layout>
    <x-slot name="header">
        <x-page-header title="Notifications" subtitle="Your in-app notification history for Tasks, Chat and Work Orders.">
            <x-slot name="actions">
                @if ($unreadCount > 0)
                    <form method="POST" action="{{ route('notifications.read-all') }}">
                        @csrf
                        <x-primary-button>Mark all read ({{ $unreadCount }})</x-primary-button>
                    </form>
                @endif
            </x-slot>
        </x-page-header>
    </x-slot>

    @cannot('notifications.receive')
        <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-2.5 text-sm text-amber-700 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
            App notifications are turned off for your account, so no new notifications will arrive. Earlier ones are still listed below.
        </div>
    @endcannot

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <a href="{{ route('notifications.index', array_filter(['unread' => $unreadOnly ? 1 : null])) }}" class="rounded-lg px-3 py-1.5 text-sm font-medium {{ ! $category ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300' }}">All</a>
        @foreach ($categoryStyles as $key => [$label])
            <a href="{{ route('notifications.index', array_filter(['category' => $key, 'unread' => $unreadOnly ? 1 : null])) }}" class="rounded-lg px-3 py-1.5 text-sm font-medium {{ $category === $key ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300' }}">{{ $label }}</a>
        @endforeach
        <a href="{{ route('notifications.index', array_filter(['category' => $category, 'unread' => $unreadOnly ? null : 1])) }}" class="ml-auto rounded-lg px-3 py-1.5 text-sm font-medium {{ $unreadOnly ? 'bg-indigo-50 text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300' : 'text-gray-500' }}">{{ $unreadOnly ? 'Showing unread only' : 'Unread only' }}</a>
    </div>

    <x-card :padded="false">
        @forelse ($notifications as $notification)
            @php
                $isUnread = is_null($notification->read_at);
                [$catLabel, $catClass, $catIcon] = $categoryStyles[$notification->data['category'] ?? ''] ?? ['General', 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300', 'bell'];
            @endphp
            <a href="{{ route('notifications.read', $notification->id) }}" class="flex items-start gap-3 border-b border-gray-100 px-5 py-3.5 last:border-0 hover:bg-gray-50 dark:border-gray-800 dark:hover:bg-gray-800/40" data-notification>
                <span class="mt-2 h-2 w-2 shrink-0 rounded-full {{ $isUnread ? 'bg-indigo-600' : 'bg-transparent' }}"></span>
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full {{ $catClass }}"><x-icon :name="$catIcon" class="h-4 w-4" /></span>
                <span class="min-w-0 flex-1">
                    <span class="block text-sm {{ $isUnread ? 'font-medium text-gray-900 dark:text-white' : 'text-gray-600 dark:text-gray-300' }}">{{ $notification->data['message'] ?? 'Notification' }}</span>
                    <span class="mt-0.5 block text-xs text-gray-400">
                        <span class="rounded px-1.5 py-0.5 text-[10px] font-semibold {{ $catClass }}">{{ $catLabel }}</span>
                        {{ $notification->created_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }} &middot; {{ $notification->created_at->diffForHumans() }}
                        @if (! $isUnread) &middot; read {{ $notification->read_at->timezone('Asia/Kolkata')->format('d M, h:i A') }} @endif
                    </span>
                </span>
            </a>
        @empty
            <div class="p-6"><x-empty-state icon="bell" title="No notifications" description="{{ $unreadOnly ? 'You\'re all caught up.' : 'Nothing here yet.' }}" /></div>
        @endforelse
    </x-card>

    <div class="mt-4">{{ $notifications->links() }}</div>
</x-app-layout>
