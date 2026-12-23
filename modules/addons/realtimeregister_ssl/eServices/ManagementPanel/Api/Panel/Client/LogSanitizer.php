<?php

declare(strict_types=1);

namespace AddonModule\RealtimeRegisterSsl\eServices\ManagementPanel\Api\Panel\Client;

class LogSanitizer
{
    /**
     * Mask the logins in raw request headers
     */
    public static function headers(string $headers): string
    {
        return preg_replace('/^(Authorization|HTTP_AUTH_PASSWD)\s*[:=][^\r\n]*/mi', '$1: ***', $headers);
    }

    /**
     * Mask private keys, also when they are url encoded or cut off
     */
    public static function privateKeys(string $text): string
    {
        return preg_replace(
            '/-----BEGIN[^-]*PRIVATE[^-]*KEY-----.*?(-----END[^-]*KEY-----|$)/s',
            '*** private key ***',
            $text
        );
    }
}
