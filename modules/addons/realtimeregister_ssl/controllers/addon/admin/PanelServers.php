<?php

namespace AddonModule\RealtimeRegisterSsl\controllers\addon\admin;

use AddonModule\RealtimeRegisterSsl\addonLibs\Lang;
use AddonModule\RealtimeRegisterSsl\addonLibs\process\AbstractController;
use AddonModule\RealtimeRegisterSsl\eServices\ManagementPanel\Api\Panel\PanelTls;
use AddonModule\RealtimeRegisterSsl\models\panelTls\Repository;

class PanelServers extends AbstractController
{
    public function indexHTML($input = [], $vars = []): array
    {
        $repository = new Repository();

        $vars['servers'] = [];
        foreach ($repository->getServers() as $server) {
            $vars['servers'][] = [
                'id' => (int)$server->id,
                'name' => $server->name,
                'type' => $server->type,
                'host' => $server->hostname ?: $server->ipaddress,
                'hasHostname' => !empty($server->hostname),
                'verify' => $repository->shouldVerify((int)$server->id),
            ];
        }
        $vars['tokenField'] = generate_token();

        return ['tpl' => 'panel_servers', 'vars' => $vars];
    }

    public function saveItemHTML($input = [], $vars = []): array
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return $this->indexHTML($input, $vars);
        }
        check_token('WHMCS.admin.default');

        $repository = new Repository();
        // Only touch the servers which were on the submitted form, others might have been added in the meantime
        $submitted = array_map('intval', (array)($_POST['server_ids'] ?? []));
        $verified = array_map('intval', (array)($_POST['verify_tls'] ?? []));

        foreach ($repository->getServers() as $server) {
            if (in_array((int)$server->id, $submitted, true)) {
                $repository->setVerify((int)$server->id, in_array((int)$server->id, $verified, true));
            }
        }

        $vars['success'] = Lang::T('messages', 'saved');

        return $this->indexHTML($input, $vars);
    }

    public function checkCertificateJSON($input = [], $vars = []): array
    {
        $server = (new Repository())->getServer((int)($input['server_id'] ?? 0));
        if (!$server) {
            return ['error' => Lang::T('messages', 'serverNotFound')];
        }

        $error = PanelTls::checkCertificate($server);
        if ($error !== null) {
            // The message can contain names from the certificate, and is shown as HTML
            return ['error' => Lang::T('messages', 'checkFailed') . ' ' . htmlspecialchars($error)];
        }

        return ['success' => Lang::T('messages', 'checkSucceeded')];
    }
}
