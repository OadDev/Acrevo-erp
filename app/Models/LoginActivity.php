<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoginActivity extends Model
{
    protected $fillable = [
        'user_id', 'user_name', 'user_email', 'role_name',
        'login_at', 'logout_at', 'ip_address', 'user_agent', 'device', 'status',
    ];

    protected function casts(): array
    {
        return [
            'login_at' => 'datetime',
            'logout_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The persisted status says "active" (still logged in, as far as an
     * explicit logout goes), "logged_out" (a real logout happened), or
     * "auto_logout_inactivity" (the WFH idle-logout middleware forced it
     * closed - see App\Support\WfhAutoLogout). A session still "active"
     * but older than the app's own session lifetime was, in practice,
     * interrupted - the browser closed, the device lost power, or it
     * simply expired - computed here rather than by a scheduled job, so
     * it doesn't depend on one being configured on whatever server this
     * is deployed to.
     */
    public function effectiveStatus(): string
    {
        if (in_array($this->status, ['logged_out', 'auto_logout_inactivity'], true)) {
            return $this->status;
        }

        $expiresAt = $this->login_at->copy()->addMinutes((int) config('session.lifetime'));

        return $expiresAt->isPast() ? 'interrupted' : 'active';
    }

    public function effectiveStatusLabel(): string
    {
        return match ($this->effectiveStatus()) {
            'logged_out' => 'Logged Out',
            'auto_logout_inactivity' => 'Auto Logout — Inactivity',
            'interrupted' => 'Interrupted / Auto-Expired',
            default => 'Active',
        };
    }

    public function durationLabel(): string
    {
        $end = $this->logout_at ?? now();
        $seconds = $this->login_at->diffInSeconds($end);

        if (! in_array($this->status, ['logged_out', 'auto_logout_inactivity'], true) && $this->effectiveStatus() === 'interrupted') {
            // The session was never explicitly closed, so "duration" past
            // its own lifetime isn't a real measurement of how long
            // someone was active - cap the displayed figure there instead
            // of showing an ever-growing number for a stale row.
            $seconds = min($seconds, (int) config('session.lifetime') * 60);
        }

        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        if ($hours > 0) {
            return "{$hours}h {$minutes}m";
        }

        return $minutes > 0 ? "{$minutes}m" : (intdiv($seconds, 1) > 0 ? $seconds.'s' : '—');
    }
}
