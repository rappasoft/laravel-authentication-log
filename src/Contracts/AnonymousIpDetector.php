<?php

namespace Rappasoft\LaravelAuthenticationLog\Contracts;

interface AnonymousIpDetector
{
    /**
     * What a public IP address belongs to: 'vpn', 'tor', both, or nothing.
     * Called while the user waits for the login to finish, so keep a short timeout.
     *
     * @return array<int, string>
     *
     * @throws \Throwable When the answer isn't known. The login goes through and isn't flagged.
     */
    public function detect(string $ip): array;
}
