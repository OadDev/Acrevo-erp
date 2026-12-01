<?php

namespace App\Http\Middleware;

use App\Models\LoginActivity;
use App\Support\WfhAutoLogout;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Backend-enforced counterpart to the client-side idle timer (see
 * resources/js/wfh-idle-logout.js) - a user in scope (WFH employee, or
 * any role Admin has added under Settings) who makes no request for
 * longer than the configured idle period is force-logged-out here,
 * independent of whether their browser's own JS ever ran. The session
 * timestamp this checks is refreshed by ordinary navigation and by the
 * client's periodic heartbeat ping alike, so genuine activity (not just
 * page loads) keeps it alive.
 */
class EnforceWfhIdleLogout
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            return $next($request);
        }

        $user = Auth::user();

        if (! WfhAutoLogout::appliesTo($user)) {
            return $next($request);
        }

        $lastActivity = $request->session()->get('wfh_last_activity_at');

        if ($lastActivity && now()->diffInMinutes(\Illuminate\Support\Carbon::parse($lastActivity), true) >= WfhAutoLogout::idleMinutes()) {
            LoginActivity::where('user_id', $user->id)
                ->where('status', 'active')
                ->update(['logout_at' => now(), 'status' => 'auto_logout_inactivity']);

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('status', 'You were logged out due to inactivity.');
        }

        $request->session()->put('wfh_last_activity_at', now()->toIso8601String());

        return $next($request);
    }
}
