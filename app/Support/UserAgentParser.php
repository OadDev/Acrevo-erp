<?php

namespace App\Support;

/**
 * A minimal, dependency-free OS/browser label for the Login Activity
 * audit - good enough to tell devices apart at a glance, not a full
 * user-agent parsing library.
 */
class UserAgentParser
{
    public static function label(?string $userAgent): ?string
    {
        if (! $userAgent) {
            return null;
        }

        return self::os($userAgent).' - '.self::browser($userAgent);
    }

    private static function os(string $ua): string
    {
        return match (true) {
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Mac OS X') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'Unknown OS',
        };
    }

    private static function browser(string $ua): string
    {
        return match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'CriOS') => 'Chrome',
            str_contains($ua, 'FxiOS') => 'Firefox',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Safari/') && str_contains($ua, 'Version/') => 'Safari',
            default => 'Unknown Browser',
        };
    }
}
