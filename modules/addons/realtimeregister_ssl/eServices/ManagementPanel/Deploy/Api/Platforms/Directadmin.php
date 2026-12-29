<?php

declare(strict_types=1);

namespace AddonModule\RealtimeRegisterSsl\eServices\ManagementPanel\Deploy\Api\Platforms;

use AddonModule\RealtimeRegisterSsl\eServices\ManagementPanel\Client\Client;
use AddonModule\RealtimeRegisterSsl\addonLibs\exceptions\DeployException;
use http\Message\Parser;

class Directadmin extends Client implements PlatformInterface
{
    private int $port = 2222;

    private array $uri = [
        'CMD_API_SSL' => 'CMD_API_SSL'
    ];

    private string $contentType = "Content-Type: text/plain";

    public function __construct(array $params)
    {
        $params['contentType'] = $this->contentType;
        $params['API_PORT'] = $params['API_PORT'] ?? $this->port;
        $params['debug'] = 'on';
        parent::__construct($params);
    }


    public function uploadCertificate(string $domain, string $crt)
    {
        return "success";
    }

    /**
     * @return string
     * @throws DeployException
     */
    public function installCertificate(string $domain, string $key, string $crt, string $csr = null, string $ca = null): string
    {
        $argv = [
            'action' => "save",
            'domain' => $this->normalizeDomain($domain),
            'type' => "paste",
            'certificate' => $crt . "\r\n" . $key . "\r\n"
        ];

        // In the body, as urls end up in access logs and error messages
        $this->request($this->url($this->uri['CMD_API_SSL']), 'POST', ['form_params' => $argv]);

        if ($ca) {
            return $this->installCaBundle($this->normalizeDomain($domain), $ca);
        }

        return "Success";
    }

    /**
     * @throws DeployException
     */
    private function installCaBundle(string $domain, string $ca) : string {
        $argv = [
            'action' => "save",
            'domain' => $domain,
            'type' => "cacert",
            'active' => "yes",
            'cacert' => $ca
        ];
        $this->request($this->url($this->uri['CMD_API_SSL']), 'POST', ['form_params' => $argv]);

        return "Success";
    }

    /**
     * @return mixed
     */
    protected function getAuth() : array
    {
        return [$this->args['API_USER'], $this->args['API_PASSWORD']];
    }

    protected function getBaseUrl()
    {
        return $this->args['API_URL']
            . ':'
            . $this->args['API_PORT']
            . '/';
    }

    protected function getErrorReason(string $body): ?string
    {
        $error = json_decode($body, true);
        if (!is_array($error)) {
            parse_str($body, $error);
        }

        $reasons = [];
        foreach (['text', 'details', 'message', 'reason'] as $field) {
            if (!empty($error[$field]) && is_string($error[$field])) {
                $reasons[] = trim($error[$field]);
            }
        }

        return $reasons ? implode(' - ', $reasons) : null;
    }

    /**
     * @param mixed $response
     * @return mixed
     * @throws DeployException
     */
    protected function parseResponse($response) : array
    {
        parse_str(urldecode($response), $output);
        if (isset($output['error']) && $output['error'] == 1) {
            throw new DeployException($output['text'] . "\n" . $output['details']);
        }

        return $output;
    }
}
