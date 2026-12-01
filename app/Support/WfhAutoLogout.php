<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;

/**
 * Admin-configurable idle auto-logout for WFH employees (Employee::is_wfh),
 * extendable to any other role from Settings. Shared between the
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

        if ($user->employee?->is_wfh) {
            return true;
        }

        return $user->hasAnyRole(self::extraRoles());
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
