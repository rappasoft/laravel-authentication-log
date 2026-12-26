<?php

namespace Rappasoft\LaravelAuthenticationLog\Detectors;

use Illuminate\Support\Facades\Http;
use Rappasoft\LaravelAuthenticationLog\Contracts\AnonymousIpDetector;
use RuntimeException;

/**
 * Asks https://vpndetection.io, with the key in services.vpndetection.key.
 */
class VpnDetection implements AnonymousIpDetector
{
    public function detect(string $ip): array
    {
        $key = config('services.vpndetection.key') ?: throw new RuntimeException('services.vpndetection.key is not set');

        $answer = Http::connectTimeout(2)->timeout(3)
            ->withToken($key)
            ->withUserAgent('laravel-authentication-log')
            ->get('https://api.vpndetection.io/'.$ip)
            ->throw()
            ->json();

        // A missing flag isn't a no
        if (! isset($answer['is_vpn'], $answer['is_tor'])) {
            throw new RuntimeException('The answer has no VPN or Tor flag');
        }

        return array_keys(array_filter(['vpn' => $answer['is_vpn'] === true, 'tor' => $answer['is_tor'] === true]));
    }
}
