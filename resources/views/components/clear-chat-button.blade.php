@props(['thread', 'label' => 'Clear Chat'])

{{--
    Clear Chat for any chat surface - Conversation (direct/group/record
    discussion), Ticket or Approval Request. Renders nothing unless the
    current user holds this chat module's chat_clear.* permission AND can
    reach this specific thread (ChatClearService::canClear()).
--}}
@php
    $chatClearService = app(\App\Services\ChatClearService::class);
    $canClearChat = $thread && $chatClearService->canClear(auth()->user(), $thread);
@endphp

@if ($canClearChat)
    @php
        $modalName = 'clear-chat-'.$chatClearService->kindFor($thread).'-'.$thread->getKey();
        $chatTypeLabel = \App\Services\ChatClearService::CHAT_TYPES[$chatClearService->chatTypeFor($thread)] ?? 'Chat';
    @endphp
    <div {{ $attributes->merge(['class' => 'inline-block']) }} x-data>
        <button type="button" x-on:click.prevent="$dispatch('open-modal', @js($modalName))" class="inline-flex shrink-0 items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-medium text-rose-600 hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-500/10" data-clear-chat-button>
            <x-icon name="trash" class="h-3.5 w-3.5" /> {{ $label }}
        </button>

        <x-modal :name="$modalName" max-width="md">
            <form method="POST" action="{{ route('chat-clear.store', [$chatClearService->kindFor($thread), $thread->getKey()]) }}" class="p-6 text-left">
                @csrf
                <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">Clear this chat?</h2>
                <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">
                    All messages and attachments currently in this {{ strtolower($chatTypeLabel) }} will be cleared from the chat for everyone who can see it.
                </p>
                <p class="mt-2 text-xs text-gray-500 dark:text-gray-500">
                    Nothing is permanently deleted - the full history is kept for Admin audit and can be restored by an Admin.
                </p>
                <div class="mt-6 flex justify-end gap-3">
                    <x-secondary-button x-on:click="$dispatch('close')">Cancel</x-secondary-button>
                    <x-danger-button>Yes, Clear Chat</x-danger-button>
                </div>
            </form>
        </x-modal>
    </div>
@endif
