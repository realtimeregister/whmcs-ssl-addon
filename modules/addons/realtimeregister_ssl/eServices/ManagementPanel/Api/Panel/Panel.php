<?php

declare(strict_types=1);

namespace AddonModule\RealtimeRegisterSsl\eServices\ManagementPanel\Api\Panel;

use Illuminate\Database\Capsule\Manager as Capsule;

class Panel
{
    protected $params;

    public $instance;

    public function __construct($domain, int $clientId, $sid = null)
    {
        $this->params = $this->getPanelData($domain, $clientId, $sid);
    }

    public static function getPanelData($domain, int $clientId, $sid = null)
    {
        $result = Capsule::table('tblhosting AS hosting')
            ->join('tblservers AS server', function ($join) {
                $join->on('server.id', '=', 'hosting.server');
            })
            ->when(isset($sid) || isset($domain), function ($query) use ($sid, $domain) {
                if ($sid) {
                    return $query->where('hosting.id', $sid);
                } else {
                    return $query->where('hosting.domain', $domain);
                }
            })
            ->where([
                ['hosting.userid', '=', $clientId],
                ['hosting.server', '>', 0],
                ['hosting.domainstatus', '=', 'Active'],
            ])
            ->first([
                'hosting.domain',
                'hosting.domainstatus',
                'server.ipaddress',
                'server.hostname',
                'server.type',
                Capsule::raw("IF(server.type='plesk', server.username, hosting.username) AS username"),
                Capsule::raw("IF(server.type='plesk', server.password, hosting.password) AS password"),
                'server.username AS serveruser',
                'server.password AS serverpass',
                'server.port',
                'server.secure',
            ]);

        if ($result) {
            $protocol = $result->secure == 'on' ? 'https' : 'http';

            return [
                'API_URL' => sprintf("%s://%s", $protocol, $result->hostname ?: $result->ipaddress),
                'API_USER' => $result->username,
                'API_PORT' => $result->port,
                'SERVER_USER' => $result->serveruser,
                'SERVER_PASS' => decrypt($result->serverpass, $GLOBALS['cc_encryption_hash']),
                'API_PASSWORD' => decrypt($result->password, $GLOBALS['cc_encryption_hash']),
                'platform' => $result->type,
                'domain' => $result->domain,
                'ip' => $result->ipaddress,
                'status' => $result->domainstatus,
                'allowance' => self::getPanelsFunction($result->type),
            ];
        }

        return false;
    }

    public static function getPanelsFunction($platform)
    {
        switch ($platform) {
            case "cpanel":
            case "directadmin-extended":
            case "directadmin":
                $allowance = [
                    'dns' => true,
                    'file' => true,
                    'deploy' => true,
                    'nokey' => true,
                ];
                break;
            case "plesk":
                $allowance = [
                    'dns' => true,
                    'file' => true,
                    'deploy' => true,
                    'nokey' => false,
                ];
                break;
            default:
                $allowance = false;
                break;
        }

        return $allowance;
    }
}
