@props([
    'conversation',
    'title' => 'Discussion',
    'subtitle' => 'Internal notes and conversation about this record - not visible to the client.',
    'storeUrl' => null,
    'pollUrl' => null,
])

<x-card :padded="false">
    <div class="flex items-start justify-between gap-3 border-b border-gray-100 p-4 dark:border-gray-800">
        <div>
            <h3 class="text-sm font-semibold text-gray-500">{{ $title }}</h3>
            <p class="text-xs text-gray-400">{{ $subtitle }}</p>
        </div>
        <x-clear-chat-button :thread="$conversation" />
    </div>
    <div class="p-3">
        <x-chat-thread :conversation="$conversation" :messages="$conversation->messages" compact :store-url="$storeUrl" :poll-url="$pollUrl" />
    </div>
</x-card>
