<?php

declare(strict_types=1);

namespace AddonModule\RealtimeRegisterSsl\eServices\ManagementPanel\Api\Panel;

use Exception;

/**
 * How to connect with cPanel, based on the data of Panel::getPanelData()
 *
 * cPanel refuses the password of an account for API calls by default (skiphttpauth=1). So calls are done through WHM
 * with the login of the WHMCS server, on behalf of the account. This way cPanel still limits them to that account.
 * Only when the WHMCS server has no login, the username and password of the account itself are used.
 */
class CpanelConnection
{
    private const CPANEL_PORT = 2083;
    public const WHM_PORT = 2087;

    public static function usesWhm(array $params): bool
    {
        return !empty($params['SERVER_USER']) && (!empty($params['SERVER_TOKEN']) || !empty($params['SERVER_PASS']));
    }

    public static function getPort(array $params): int
    {
        $port = (int)($params['API_PORT'] ?? 0);
        if (!self::usesWhm($params)) {
            return $port ?: self::CPANEL_PORT;
        }

        return self::getWhmPort($port);
    }

    /**
     * The login of the server is never sent over http, also not in the test environment
     */
    public static function getUrl(array $params): string
    {
        return self::usesWhm($params) ? preg_replace('/^http:/', 'https:', $params['API_URL']) : $params['API_URL'];
    }

    /**
     * The WHM API is not available on the cPanel ports, and 2086 does not support TLS
     */
    public static function getWhmPort(int $port): int
    {
        return in_array($port, [0, 2082, 2083, 2086], true) ? self::WHM_PORT : $port;
    }

    /**
     * @return string The value for the Authorization header
     */
    public static function getAuthorization(array $params): string
    {
        if (!self::usesWhm($params)) {
            return 'Basic ' . base64_encode($params['API_USER'] . ':' . $params['API_PASSWORD']);
        }

        if (!empty($params['SERVER_TOKEN'])) {
            return 'whm ' . $params['SERVER_USER'] . ':' . $params['SERVER_TOKEN'];
        }

        return 'Basic ' . base64_encode($params['SERVER_USER'] . ':' . $params['SERVER_PASS']);
    }

    /**
     * @param int $version 2 for cPanel API 2, 3 for UAPI
     * @throws Exception
     */
    public static function getUri(array $params, int $version, string $module, string $function): string
    {
        $query = [
            'cpanel_jsonapi_apiversion' => $version,
            'cpanel_jsonapi_module' => $module,
            'cpanel_jsonapi_func' => $function,
        ];

        if (self::usesWhm($params)) {
            // Never call WHM without an account, as it would not be limited to one
            if (empty($params['API_USER'])) {
                throw new Exception('The hosting service has no cPanel username');
            }
            $query['cpanel_jsonapi_user'] = strtolower($params['API_USER']);
        }

        return 'json-api/cpanel?' . http_build_query($query);
    }
}
