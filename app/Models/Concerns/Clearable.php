<?php

namespace App\Models\Concerns;

use App\Models\ChatClear;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A chat message/comment that a "Clear Chat" can hide without deleting.
 *
 * The global scope keeps cleared rows out of every ordinary query - thread
 * views, polling, unread counts, latest-message previews, PDFs, ZIPs,
 * global search - exactly as if they had been deleted, while the row and
 * its media stay in the database. Admin's Cleared Chats audit screen reads
 * them back with withCleared()/onlyCleared().
 */
trait Clearable
{
    public const CLEARED_SCOPE = 'not_cleared';

    public static function bootClearable(): void
    {
        static::addGlobalScope(self::CLEARED_SCOPE, function (Builder $query) {
            $query->whereNull($query->getModel()->qualifyColumn('cleared_at'));
        });
    }

    public function initializeClearable(): void
    {
        $this->mergeCasts(['cleared_at' => 'datetime']);
    }

    public function scopeWithCleared(Builder $query): Builder
    {
        return $query->withoutGlobalScope(self::CLEARED_SCOPE);
    }

    public function scopeOnlyCleared(Builder $query): Builder
    {
        return $query->withoutGlobalScope(self::CLEARED_SCOPE)->whereNotNull($this->qualifyColumn('cleared_at'));
    }

    public function chatClear(): BelongsTo
    {
        return $this->belongsTo(ChatClear::class);
    }

    public function isCleared(): bool
    {
        return $this->cleared_at !== null;
    }
}
