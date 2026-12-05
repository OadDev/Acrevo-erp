<?php

namespace App\Http\Controllers;

use App\Models\ChatClear;
use App\Services\ChatClearService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ChatClearController extends Controller
{
    public function __construct(private readonly ChatClearService $chatClears) {}

    /**
     * Clear Chat from any chat surface. {kind} is conversation, ticket or
     * approval-request; the per-module permission and the thread-level
     * access check both live in ChatClearService::canClear().
     */
    public function store(Request $request, string $kind, string $id): RedirectResponse
    {
        $class = ChatClearService::THREAD_KINDS[$kind] ?? abort(404);
        $thread = $class::findOrFail($id);

        abort_unless($this->chatClears->canClear($request->user(), $thread), 403);

        $clear = $this->chatClears->clear($thread, $request->user());

        return back()->with('success', $clear
            ? "Chat cleared ({$clear->message_count} message(s) hidden). Admin can still review or restore them."
            : 'There was nothing to clear.');
    }

    /**
     * Admin audit: every Clear Chat ever done, filterable by module.
     */
    public function index(Request $request): View
    {
        $chatType = array_key_exists((string) $request->get('chat_type'), ChatClearService::CHAT_TYPES) ? $request->get('chat_type') : null;
        $status = in_array($request->get('status'), ['cleared', 'restored'], true) ? $request->get('status') : null;

        $clears = ChatClear::query()
            ->with(['clearedBy', 'restoredBy', 'thread'])
            ->when($chatType, fn ($q) => $q->where('chat_type', $chatType))
            ->when($status === 'cleared', fn ($q) => $q->whereNull('restored_at'))
            ->when($status === 'restored', fn ($q) => $q->whereNotNull('restored_at'))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('admin.chat-clears.index', [
            'clears' => $clears,
            'chatTypes' => ChatClearService::CHAT_TYPES,
            'chatType' => $chatType,
            'status' => $status,
            'service' => $this->chatClears,
        ]);
    }

    /**
     * Admin audit: the exact messages and attachments one clear hid.
     */
    public function show(ChatClear $chatClear): View
    {
        $items = $chatClear->clearedItems()->with(['user', 'media'])->orderBy('created_at')->get();

        return view('admin.chat-clears.show', [
            'clear' => $chatClear->load(['clearedBy', 'restoredBy']),
            'items' => $items,
            'threadLabel' => $this->chatClears->threadLabel($chatClear),
            'threadUrl' => $this->chatClears->threadUrl($chatClear),
        ]);
    }

    public function restore(Request $request, ChatClear $chatClear): RedirectResponse
    {
        if ($chatClear->isRestored()) {
            return back()->with('success', 'This chat was already restored.');
        }

        $count = $this->chatClears->restore($chatClear, $request->user());

        return back()->with('success', "Restored {$count} message(s) to the chat.");
    }
}
