<?php

declare(strict_types=1);

namespace AddonModule\RealtimeRegisterSsl\eServices\ManagementPanel\Deploy\Api\Platforms;

use AddonModule\RealtimeRegisterSsl\eServices\ManagementPanel\Api\Panel\CpanelConnection;
use AddonModule\RealtimeRegisterSsl\eServices\ManagementPanel\Client\Client;
use AddonModule\RealtimeRegisterSsl\addonLibs\exceptions\DeployException;
use Exception;

class Cpanel extends Client implements PlatformInterface
{
    private string $contentType = "Content-Type: application/x-www-form-urlencoded";

    public function __construct(array $params)
    {
        $params['contentType'] = $this->contentType;
        $params['API_PORT'] = CpanelConnection::getPort($params);
        $params['API_URL'] = CpanelConnection::getUrl($params);
        $params['debug'] = 'on';
        parent::__construct($params);
    }

    /**
     * @return string
     */
    public function uploadCertificate(string $domain, string $crt)
    {
        return "success";
    }

    /**
     * @param $domain
     * @param $key
     * @param $crt
     * @param null $csr
     * @param null $ca
     * @return string
     * @throws DeployException
     */
    public function installCertificate($domain, $key, $crt, $csr = null, $ca = null): string
    {
        $domains = [$this->normalizeDomain($domain)];
        if ($this->isWildcard($domain)) {
            array_push($domains, ...$this->getAllSubDomains($this->normalizeDomain($domain)));
        }

        foreach ($domains as $domain) {
            $args = [
                'domain' => $this->normalizeDomain($domain),
                'cert' => $crt,
                'key' => $key
            ];
            if (isset($ca)) {
                $args['cab'] = $ca;
            }

            // In the body, as urls end up in access logs and error messages
            $this->call('SSL', 'install_ssl', $args);
        }

        return "success";
    }

    /**
     * @throws DeployException
     */
    protected function getAllSubDomains(string $domain) : array {
        $response = $this->call('DomainInfo', 'list_domains');
        $subDomains = [];
        foreach ($response['data']['sub_domains'] ?? [] as $subDomain) {
            if (str_ends_with($subDomain, '.' . $domain)) {
                $subDomains[] = $subDomain;
            }
        }
        return $subDomains;
    }

    /**
     * Call a UAPI function
     *
     * @throws DeployException
     */
    private function call(string $module, string $function, array $args = []): array
    {
        try {
            $uri = CpanelConnection::usesWhm($this->args)
                ? CpanelConnection::getUri($this->args, 3, $module, $function)
                : 'execute/' . $module . '/' . $function;
        } catch (Exception $e) {
            throw new DeployException($e->getMessage());
        }

        return $this->request($this->url($uri), 'POST', [
            'form_params' => $args,
            // Do not send the login to another location
            'allow_redirects' => false,
        ]);
    }

    protected function getAuthorization(): string
    {
        return CpanelConnection::getAuthorization($this->args);
    }

    protected function getAuth() : array
    {
        return [$this->args['API_USER'], $this->args['API_PASSWORD']];
    }

    protected function getBaseUrl() : string
    {
        return $this->args['API_URL']
            . ':'
            . $this->args['API_PORT']
            . '/';
    }

    /**
     * @throws DeployException
     */
    protected function parseResponse(string $response) {
        $response = json_decode($response, true);

        // WHM wraps the result of the called function
        $result = $response['result'] ?? $response['data']['uapi'] ?? $response;
        if (is_array($result) && !empty($result['errors'])) {
            throw new DeployException($result['errors'][0]);
        }

        // Anything without a successful status did not work, like the login page or missing permissions in WHM
        if (!is_array($result) || empty($result['status'])) {
            throw new DeployException(
                $response['cpanelresult']['error']
                ?? $response['metadata']['reason']
                ?? 'Unexpected response from cPanel'
            );
        }

        return $result;
    }
}
