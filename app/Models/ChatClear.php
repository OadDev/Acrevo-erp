<?php

namespace App\Models;

use App\Services\ChatClearService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One "Clear Chat" action: which thread, who cleared it, when, and how many
 * messages it hid. The hidden messages point back here via chat_clear_id,
 * so Admin can review exactly what one clear removed and restore it.
 */
class ChatClear extends Model
{
    protected $fillable = ['chat_type', 'thread_type', 'thread_id', 'cleared_by', 'message_count', 'restored_at', 'restored_by'];

    protected function casts(): array
    {
        return ['restored_at' => 'datetime', 'message_count' => 'integer'];
    }

    public function thread(): MorphTo
    {
        return $this->morphTo();
    }

    public function clearedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cleared_by');
    }

    public function restoredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'restored_by');
    }

    public function isRestored(): bool
    {
        return $this->restored_at !== null;
    }

    public function chatTypeLabel(): string
    {
        return ChatClearService::CHAT_TYPES[$this->chat_type] ?? ucwords(str_replace('_', ' ', $this->chat_type));
    }

    /**
     * The messages/comments this clear hid (still hidden or not).
     */
    public function clearedItems(): Builder
    {
        return app(ChatClearService::class)->itemsQuery($this->thread_type)
            ->withCleared()
            ->where('chat_clear_id', $this->id);
    }
}
