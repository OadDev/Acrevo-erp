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

        $activity = LoginActivity::where('user_id', $event->user->id)
            ->where('status', 'active')
            ->latest('login_at')
            ->first();

        $activity?->update(['logout_at' => now(), 'status' => 'logged_out']);
    }
}
