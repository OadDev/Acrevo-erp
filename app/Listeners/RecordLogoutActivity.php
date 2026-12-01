<?php

namespace App\Listeners;

use App\Models\LoginActivity;
use Illuminate\Auth\Events\Logout;

class RecordLogoutActivity
{
    public function handle(Logout $event): void
    {
        if (! $event->user) {
            return;
        }

        // Every row still "active" for this user, not just the most recent
        // one - if this listener (or the service provider that registers
        // it) somehow ran more than once for the one real login, there
        // must be no stray "active" row left for a second firing (of this
        // listener, or of EnforceWfhIdleLogout) to pick up and mislabel.
        LoginActivity::where('user_id', $event->user->id)
            ->where('status', 'active')
            ->update(['logout_at' => now(), 'status' => 'logged_out']);
    }
}
