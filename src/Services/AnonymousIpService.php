<?php

namespace Rappasoft\LaravelAuthenticationLog\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class AnonymousIpService
{
    private const CACHE_PREFIX = 'authentication-log:anonymous-ip:';

    /**
     * Which of the configured kinds the address is. Empty as well when it isn't known,
     * so a login always goes through, whatever the detector or the cache does.
     *
     * @return array<int, string>
     */
    public static function check(string $ip): array
    {
        $detector = config('authentication-log.suspicious.anonymous_ips.detector');

        // Private and reserved addresses never leave the server
        if (! $detector || ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
            return [];
        }

        try {
            $kinds = (array) config('authentication-log.suspicious.anonymous_ips.kinds', ['vpn', 'tor']);

            return array_values(array_intersect($kinds, self::lookup($detector, $ip)));
        } catch (Throwable $e) {
            Log::warning('Anonymous IP lookup failed', ['ip' => $ip, 'error' => $e->getMessage()]);

            return [];
        }
    }

    private static function lookup(string $detector, string $ip): array
    {
        $cached = Cache::get(self::CACHE_PREFIX.$ip);

        if (is_array($cached)) {
            return $cached;
        }

        if (Cache::get(self::CACHE_PREFIX.'paused')) {
            return [];
        }

        try {
            $found = app($detector)->detect($ip);
        } catch (Throwable $e) {
            // Otherwise every login waits for the timeout while the detector is down
            Cache::put(self::CACHE_PREFIX.'paused', true, now()->addMinute());

            throw $e;
        }

        // The answer is good even if it can't be stored
        rescue(fn () => Cache::put(self::CACHE_PREFIX.$ip, $found, now()->addHour()));

        return $found;
    }
}
