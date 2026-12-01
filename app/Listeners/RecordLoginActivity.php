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
