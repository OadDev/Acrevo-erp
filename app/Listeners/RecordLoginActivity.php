<?php

namespace App\Listeners;

use App\Models\LoginActivity;
use App\Support\UserAgentParser;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;

class RecordLoginActivity
{
    public function __construct(private readonly Request $request)
    {
    }

    public function handle(Login $event): void
    {
        // Defensive against this listener somehow firing more than once for
        // the one real login (observed in this app's own test environment,
        // where a single request boots the service provider - and so
        // re-registers this listener - twice): a session already recording
        // the same user as active from the last few seconds is the same
        // login, not a second one.
        $alreadyRecorded = LoginActivity::where('user_id', $event->user->id)
            ->where('status', 'active')
            ->where('login_at', '>=', now()->subSeconds(5))
            ->exists();

        if ($alreadyRecorded) {
            return;
        }

        LoginActivity::create([
            'user_id' => $event->user->id,
            'user_name' => $event->user->name,
            'user_email' => $event->user->email,
            'role_name' => $event->user->getRoleNames()->first(),
            'login_at' => now(),
            'ip_address' => $this->request->ip(),
            'user_agent' => $this->request->userAgent(),
            'device' => UserAgentParser::label($this->request->userAgent()),
            'status' => 'active',
        ]);
    }
}
