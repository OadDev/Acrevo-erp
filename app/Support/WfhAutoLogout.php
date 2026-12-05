<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;

/**
 * Admin-configurable idle auto-logout for WFH users: an individual user
 * granted WFH for a set number of days (UserWfhGrant), an employee marked
 * WFH on their record (Employee::is_wfh), or anyone in a role ticked on
 * the Settings page. Shared between the
 * enforcing middleware and the layout, so both agree on exactly who it
 * applies to and what the configured idle period is.
 */
class WfhAutoLogout
{
    public const DEFAULT_IDLE_MINUTES = 10;

    public static function appliesTo(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return self::source($user) !== null;
    }

    /**
     * Why WFH applies to this user right now, or null if it doesn't:
     * 'user' (an individual, time-limited WFH grant for just this person),
     * 'employee' (marked WFH on their Employee record), or 'role' (their
     * whole role was ticked on the WFH settings page).
     */
    public static function source(?User $user): ?string
    {
        if (! $user) {
            return null;
        }

        if ($user->wfhGrants()->active()->exists()) {
            return 'user';
        }

        if ($user->employee?->is_wfh) {
            return 'employee';
        }

        return $user->hasAnyRole(self::extraRoles()) ? 'role' : null;
    }

    public static function idleMinutes(): int
    {
        return max(2, (int) Setting::get('wfh_auto_logout.idle_minutes', (string) self::DEFAULT_IDLE_MINUTES));
    }

    /**
     * @return array<int, string>
     */
    public static function extraRoles(): array
    {
        $raw = (string) Setting::get('wfh_auto_logout.extra_roles', '');

        return array_values(array_filter(array_map('trim', explode(',', $raw))));
    }

    public static function setExtraRoles(array $roles): void
    {
        Setting::set('wfh_auto_logout.extra_roles', implode(',', $roles));
    }
}
