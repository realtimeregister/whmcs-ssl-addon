<?php

namespace AddonModule\RealtimeRegisterSsl\eServices\provisioning;

use AddonModule\RealtimeRegisterSsl\addonLibs\Lang;
use AddonModule\RealtimeRegisterSsl\eModels\whmcs\service\SSL;
use AddonModule\RealtimeRegisterSsl\eProviders\ApiProvider;
use AddonModule\RealtimeRegisterSsl\eRepository\whmcs\config\Countries;
use AddonModule\RealtimeRegisterSsl\eServices\ManagementPanel\Api\Panel\Panel;
use AddonModule\RealtimeRegisterSsl\eServices\ManagementPanel\Deploy\Manage;
use AddonModule\RealtimeRegisterSsl\eServices\ManagementPanel\Dns\DnsControl;
use AddonModule\RealtimeRegisterSsl\eServices\ManagementPanel\File\FileControl;
use AddonModule\RealtimeRegisterSsl\models\apiConfiguration\Repository as ApiConfRepo;
use AddonModule\RealtimeRegisterSsl\models\logs\Repository as LogsRepo;
use AddonModule\RealtimeRegisterSsl\models\orders\Repository as OrderRepo;
use AddonModule\RealtimeRegisterSsl\models\whmcs\pricing\BillingCycle;
use DateTimeImmutable;
use Exception;
use RealtimeRegister\Api\CertificatesApi;
use RealtimeRegister\Domain\Product;
use RealtimeRegister\Exceptions\BadRequestException;

trait SSLUtils
{
    public function getSansLimit(array $params)
    {
        $sanEnabledForWHMCSProduct = $params[ConfigOptions::PRODUCT_ENABLE_SAN] === 'on';
        if (!$sanEnabledForWHMCSProduct) {
            return 0;
        }
        $includedSans = (int)$params[ConfigOptions::PRODUCT_INCLUDED_SANS];
        $boughtSans = (int)$params['configoptions'][ConfigOptions::OPTION_SANS_COUNT];
        return $includedSans + $boughtSans;
    }

    function parsePeriod($billingCycle)
    {
        switch (strtolower($billingCycle)) {
            case BillingCycle::BIENNIALLY:
                return 24;
            case BillingCycle::TRIENNIALLY:
                return 36;
            default:
                return 12;
        }
    }

    public function getSansLimitWildcard(array $params)
    {
        $sanEnabledForWHMCSProduct = $params[ConfigOptions::PRODUCT_ENABLE_SAN_WILDCARD] === 'on';
        if (!$sanEnabledForWHMCSProduct) {
            return 0;
        }
        $includedSans = (int)$params[ConfigOptions::PRODUCT_INCLUDED_SANS_WILDCARD];
        $boughtSans = (int)$params['configoptions'][ConfigOptions::OPTION_SANS_WILDCARD_COUNT];
        return $includedSans + $boughtSans;
    }

    public function getSanDomainCount(array $sanDomains, string $commonName, $productBrand): int
    {
        $count = 0;
        foreach ($sanDomains as $domain) {
            if (in_array('WWW_INCLUDED', $productBrand->features) && str_starts_with($domain, 'www.')) {
                $normalizedDomain = preg_replace('/^www\./', '', $domain);
            } elseif (in_array('NON_WWW_INCLUDED', $productBrand->features) && !str_starts_with($domain, 'www.')) {
                $normalizedDomain = 'www.' . $domain;
            } else {
                $normalizedDomain = $domain;
            }

            if ($normalizedDomain !== $commonName) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * @throws \Exception
     */
    public function mapRequestFields(array $params, Product $product): array
    {
        $mapping = [
            'organization' => 'orgname',
            'country' => 'country',
            'state' => 'state',
            'address' => 'address1',
            'postalCode' => 'postcode',
            'city' => 'city',
            'saEmail' => 'email'
        ];

        $orgMapping = [
            'organization' => 'org_name',
            'country' => 'org_country',
            'state' => 'org_region',
            'address' => 'org_addressline1',
            'postalCode' => 'org_postalcode',
            'city' => 'org_city',
            'coc' => 'org_coc'
        ];

        $orgFields = ((array)$params['fields']) ?? [];
        $order = [];

        foreach (array_merge($product->requiredFields ?? [], $product->optionalFields ?? []) as $value) {
            if ($value === 'approver') {
                $order['approver'] = [
                    'firstName' => $params['firstname'],
                    'lastName' => $params['lastname'],
                    'jobTitle' => trim($params['jobtitle'] ?? '') ?: null,
                    'email' => $params['email'],
                    'voice' => preg_replace('/\r|\n|\s/', '', $params['phonenumber'])
                ];
            } else {
                $order[$value] = $orgFields[$orgMapping[$value]] ?: $params[$mapping[$value]];
            }
        }

        if (strlen($order['country'] > 2)) {
            $order['country'] = Countries::getInstance()
                ->getCountryCodeByName($order['country']);
        }

        return $order;
    }

    public function processAuthKeyValidation(
        string $commonName,
        string $product,
        string $csr,
        array  $dcv,
        int $clientId,
        int $serviceId
    ): bool
    {
        $logs = new LogsRepo();
        try {
            $authKeyResponse = ApiProvider::getInstance()
                ->getApi(CertificatesApi::class)
                ->generateAuthKey($product, $csr);
        } catch (\Exception $e) {
            $logs->addLog(
                $clientId,
                $serviceId,
                'error',
                '[' . $commonName . '] Error:' . $e->getMessage()
            );
            return false;
        }

        $newDcv = array_map(function ($dcvEntry) use ($authKeyResponse, $commonName) {
            $newEntry = $dcvEntry;
            $newEntry['commonName'] = str_replace('*.', '', $newEntry['commonName']);
            $newEntry['dnsRecord'] = $newEntry['commonName'];
            $newEntry['dnsType'] = 'TXT';
            $newEntry['dnsContents'] = $authKeyResponse['authKey'];
            $newEntry['fileContents'] = $authKeyResponse['authKey'];
            $newEntry['fileLocation'] = $newEntry['commonName'] . '/.well-known/pki-validation/fileauth.txt';
            return $newEntry;
        }, $dcv);
        return $this->processDcvEntries($newDcv, $clientId, $serviceId);
    }

    public function processDcvEntries(array $dcvEntries, int $clientId, int $serviceId): bool
    {
        $logs = new LogsRepo();
        $success = true;
        foreach ($dcvEntries as $dcvEntry) {
            try {
                $panelData = $this->getPanelData($dcvEntry['commonName'], $clientId);
                if (!$panelData) {
                    $success = false;
                    continue;
                }
                $panel = $panelData['panel'];
                $dcvEntry['commonName'] = $panelData['commonName'];

                if ($dcvEntry['type'] == 'FILE') {
                    $result = FileControl::create(
                        [
                            'fileLocation' => $dcvEntry['fileLocation'], // whole url,
                            'fileContents' => $dcvEntry['fileContents']
                        ],
                        $panel
                    );
                    $logs->addLog(
                        $clientId,
                        $serviceId,
                        'success',
                        'FileControl at ' . $panel['platform'] . ' for ' . $dcvEntry['commonName'] . ': ' . $result['message']
                    );
                } elseif ($dcvEntry['type'] == 'DNS') {
                    $result = DnsControl::generateRecord($dcvEntry, $panel);
                    $logs->addLog(
                        $clientId,
                        $serviceId,
                        'success',
                        'DnsControl at ' . $panel['platform'] . ' for ' . $dcvEntry['commonName'] . ': ' . $result['message']
                    );
                } else {
                    $success = false;
                }
            } catch (\Exception $e) {
                $success = false;
                $logs->addLog(
                    $clientId,
                    $serviceId,
                    'error',
                    '[' . $dcvEntry['commonName'] . '] Error:' . $e->getMessage()
                );
            }
        }
        return $success;
    }

    public function mapDcv(?array $dcv): ?array
    {
        if ($dcv === null) {
            return null;
        }
        return array_map(fn($dcvEntry) => [...$dcvEntry,
            'type' => $this->mapDcvType($dcvEntry['type'])],
            $dcv);
    }

    public function reissueCertificate(
        int    $certificateId,
        array  $orderData,
        string $commonName,
        bool   $authKey,
        int    $clientId,
        int    $serviceId
    )
    {
        $sslOrder = [
            'csr' => $orderData['csr'],
            'san' => empty($orderData['san']) ? null : $orderData['san'],
            'organization' => $orderData['organization'],
            'department' => $orderData['department'],
            'address' => $orderData['address'],
            'postalCode' => $orderData['postalCode'],
            'city' => $orderData['city'],
            'coc' => $orderData['coc'],
            'approver' => $orderData['approver'],
            'country' => null,
            'language' => null,
            'dcv' => $orderData['dcv'],
            'domainName' => $commonName,
            'authKey' => $authKey,
            'state' => $orderData['state'],
        ];
        return $this->sendRequest($certificateId, $sslOrder, $clientId, $serviceId);
    }

    private function sendRequest(int $certificateId, array $sslOrder, int $clientId, int $serviceId)
    {
        $logs = new LogsRepo();
        try {
            return ApiProvider::getInstance()
                ->getApi(CertificatesApi::class)
                ->reissueCertificate($certificateId, ...$sslOrder);
        } catch (BadRequestException $exception) {
            $logs->addLog(
                $clientId,
                $serviceId,
                'error',
                '[' . $sslOrder['domainName'] . '] Error:' . $exception->getMessage()
            );
            $decodedMessage = json_decode(str_replace('Bad Request: ', '', $exception->getMessage()), true);
            $retry = false;
            switch ($decodedMessage['type']) {
                case 'ConstraintViolationException':
                case 'ObjectExists':
                    break;
                default:
                    $retry = true;
                    break;
            }

            if ($retry && $sslOrder['authKey']) {
                return $this->sendRequest($certificateId, [...$sslOrder, 'authKey' => false]);
            }
            throw $exception;
        }
    }

    public function autoInstallCertificate(SSL $sslService): void
    {
        $apiConf = (new ApiConfRepo())->get();
        if (!$apiConf->auto_install_panel) {
            return;
        }
        $this->installCertificate($sslService);
    }

    public function installCertificate(SSL $sslService, ?string $privateKey = null): array
    {
        $logsRepo = new LogsRepo();
        $orderRepo = new OrderRepo();
        $details = (array)$sslService->configdata;
        $cert = $details['crt'];
        $caBundle = $details['ca'];
        $key = $privateKey ?? decrypt($details['private_key']);
        if (!$details['domain']) {
            return ['success' => 0];
        }
        $panelData = $this->getPanelData($details['domain'], (int)$sslService->userid);
        if (!$panelData) {
            return ['success' => 0, 'message' => 'Something went wrong, contact support'];
        }

        try {
            $manage = new Manage($panelData['panel']);
            $manage->prepareDeploy($details['domain'], $cert, $details['csr'], $key, $caBundle);
            $logsRepo->addLog(
                $sslService->userid,
                $sslService->serviceid,
                'success',
                'The certificate for the ' . $details['domain'] . ' domain has been installed correctly.'
            );
            $orderRepo->updateStatus($sslService->serviceid, 'Success');
        } catch (Exception $e) {
            $logsRepo->addLog(
                $sslService->userid,
                $sslService->serviceid,
                'error',
                '[' . $details['domain'] . '] Error: ' . $e->getMessage()
            );
            return ['success' => 0, 'message' => $e->getMessage()];
        }
        return ['success' => 1, 'message' => Lang::getInstance()->T('The certificate has been installed correctly')];
    }

    public function getPanelData(string $commonName, int $clientId): array
    {
        $domain = $this->normalizeDomain($commonName);
        while (str_contains($domain, '.')) {
            $panel = Panel::getPanelData($domain, $clientId);
            if ($panel) {
                return ['panel' => $panel, 'commonName' => $domain];
            }
            $parts = explode('.', $domain);
            array_shift($parts);
            $domain = implode('.', $parts);
        }
        return [];
    }

    public function normalizeDomain(string $commonName): string
    {
        return str_replace('*.', '', $commonName);
    }

    public function mapDcvType($type)
    {
        if ($type == null) {
            return null;
        }
        if (strtoupper($type) === 'HTTP') {
            return 'FILE';
        }
        return strtoupper($type);
    }

    /**
     * @throws Exception
     */
    public static function formatDate(string $date): string {
        return (new DateTimeImmutable($date))->format('Y-m-d H:i:s');
    }
}