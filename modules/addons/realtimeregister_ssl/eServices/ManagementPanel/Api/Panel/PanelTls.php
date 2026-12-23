<?php

declare(strict_types=1);

namespace AddonModule\RealtimeRegisterSsl\eServices\ManagementPanel\Api\Panel;

class PanelTls
{
    private const DEFAULT_PORTS = [
        'directadmin' => 2222,
        'directadmin-extended' => 2222,
        'plesk' => 8443,
    ];

    /**
     * @param array $params Panel data, see Panel::getPanelData()
     */
    public static function shouldVerify(array $params): bool
    {
        return $params['verify_tls'] ?? true;
    }

    /**
     * @param array $params Panel data, see Panel::getPanelData()
     */
    public static function curlOptions(array $params): array
    {
        $verify = self::shouldVerify($params);

        return [
            CURLOPT_SSL_VERIFYPEER => $verify,
            CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
        ];
    }

    private static function getPort(object $server): int
    {
        if ($server->type === 'cpanel') {
            return CpanelConnection::getWhmPort((int)$server->port);
        }

        return (int)$server->port ?: self::DEFAULT_PORTS[$server->type];
    }

    /**
     * Only does the TLS handshake with a panel, no request and therefore no credentials are sent.
     *
     * @return string|null The error, or null when the certificate is valid
     */
    public static function checkCertificate(object $server): ?string
    {
        $curl = curl_init();
        curl_setopt_array($curl, [
            CURLOPT_URL => 'https://' . ($server->hostname ?: $server->ipaddress),
            CURLOPT_PORT => self::getPort($server),
            CURLOPT_CONNECT_ONLY => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 10,
        ] + self::curlOptions(['verify_tls' => true]));

        $success = curl_exec($curl);
        $error = curl_error($curl);
        curl_close($curl);

        return $success === false ? ($error ?: 'Unknown error') : null;
    }
}
