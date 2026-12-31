<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Notifications\Events\NotificationSending;

/**
 * Applies to every in-app (database) notification, whichever class sends it:
 *  - users without the App Notification permission (notifications.receive)
 *    get none;
 *  - a notification with a dedupeKey() replaces the same user's older
 *    unread notification with that key instead of stacking up beside it.
 */
class NotificationGate
{
    public function handle(NotificationSending $event): bool
    {
        if ($event->channel !== 'database' || ! $event->notifiable instanceof User) {
            return true;
        }

        if (! $event->notifiable->can('notifications.receive')) {
            return false;
        }

        $key = method_exists($event->notification, 'dedupeKey') ? $event->notification->dedupeKey() : null;
        if ($key) {
            $event->notifiable->unreadNotifications()->where('data->dedupe_key', $key)->delete();
        }

        return true;
    }
}
