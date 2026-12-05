<?php

namespace App\Models;

use App\Models\Concerns\Clearable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Message extends Model implements HasMedia
{
    use Clearable, InteractsWithMedia;

    protected $fillable = ['conversation_id', 'user_id', 'body'];

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('attachments');
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function mentions(): HasMany
    {
        return $this->hasMany(MessageMention::class);
    }
}
