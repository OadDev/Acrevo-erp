<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="'Cleared Chat - '.$clear->chatTypeLabel()" :subtitle="$threadLabel">
            <x-slot name="actions">
            <x-link-button :href="route('admin.chat-clears.index')" variant="secondary">Back</x-link-button>
            @if ($threadUrl)
                <x-link-button :href="$threadUrl" variant="secondary">Open Chat</x-link-button>
            @endif
            @can('chat_clear.restore')
                @unless ($clear->isRestored())
                    <form method="POST" action="{{ route('admin.chat-clears.restore', $clear) }}" onsubmit="return confirm('Restore these {{ $clear->message_count }} message(s) back into the chat for everyone?')">
                        @csrf
                        <x-primary-button>Restore Messages</x-primary-button>
                    </form>
                @endunless
            @endcan
            </x-slot>
        </x-page-header>
    </x-slot>

    <x-card class="mb-4">
        <dl class="grid grid-cols-2 gap-4 text-sm sm:grid-cols-4">
            <div><dt class="text-xs text-gray-400">Cleared By</dt><dd class="font-medium">{{ $clear->clearedBy?->name ?? '—' }}</dd></div>
            <div><dt class="text-xs text-gray-400">Cleared On</dt><dd class="font-medium">{{ $clear->created_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</dd></div>
            <div><dt class="text-xs text-gray-400">Messages</dt><dd class="font-medium">{{ $clear->message_count }}</dd></div>
            <div>
                <dt class="text-xs text-gray-400">Status</dt>
                <dd class="font-medium">
                    @if ($clear->isRestored())
                        Restored by {{ $clear->restoredBy?->name ?? '—' }} on {{ $clear->restored_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}
                    @else
                        Hidden from the chat
                    @endif
                </dd>
            </div>
        </dl>
    </x-card>

    <x-card>
        <h3 class="mb-4 text-sm font-semibold text-gray-500">Messages hidden by this clear</h3>
        <div class="space-y-3">
            @forelse ($items as $item)
                <div class="rounded-lg border border-gray-100 p-3 dark:border-gray-800" data-cleared-item="{{ $item->id }}">
                    <div class="flex items-center justify-between text-xs text-gray-400">
                        <span class="font-semibold text-gray-700 dark:text-gray-200">{{ $item->user?->name ?? 'Unknown user' }}</span>
                        <span>{{ $item->created_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</span>
                    </div>
                    @php $text = $item->body ?? $item->comment ?? null; @endphp
                    @if (filled($text))
                        <p class="mt-1 whitespace-pre-line text-sm text-gray-700 dark:text-gray-300">{{ $text }}</p>
                    @endif
                    @if ($item->media->isNotEmpty())
                        <div class="mt-2 flex flex-wrap gap-2">
                            @foreach ($item->media as $file)
                                <a href="{{ $file->getUrl() }}" target="_blank" class="inline-flex items-center gap-1.5 rounded-lg border border-gray-200 px-2.5 py-1 text-xs text-indigo-600 hover:underline dark:border-gray-700">
                                    <x-icon name="paperclip" class="h-3.5 w-3.5" /> {{ $file->file_name }}
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>
            @empty
                <p class="text-sm text-gray-400">The messages from this clear no longer exist.</p>
            @endforelse
        </div>
    </x-card>
</x-app-layout>
