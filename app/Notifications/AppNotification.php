<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * A generic ERP in-app notification (Task / Chat / Work Order). In-app
 * only - stored in the notifications table and shown under the bell and
 * on the Notifications page. Sent through App\Services\AppNotifier.
 */
class AppNotification extends Notification
{
    public function __construct(
        public string $category,
        public string $message,
        public string $url,
        public ?string $dedupeKey = null,
        public ?string $actorName = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function dedupeKey(): ?string
    {
        return $this->dedupeKey;
    }

    public function toDatabase(object $notifiable): array
    {
        return array_filter([
            'category' => $this->category,
            'message' => $this->message,
            'url' => $this->url,
            'dedupe_key' => $this->dedupeKey,
            'actor' => $this->actorName,
        ], fn ($v) => $v !== null);
    }
}
