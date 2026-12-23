<?php

namespace AddonModule\RealtimeRegisterSsl\eServices\ManagementPanel\Api\Dns\Platform;

use AddonModule\RealtimeRegisterSsl\addonLibs\exceptions\DNSException;
use AddonModule\RealtimeRegisterSsl\eServices\ManagementPanel\Api\Dns\Client;
use AddonModule\RealtimeRegisterSsl\eServices\ManagementPanel\Api\Panel\CpanelConnection;

class Cpanel extends Client implements PlatformInterface
{
    private array $functions = [
        'ADD_ZONE_RECORD' => [2, 'ZoneEdit', 'add_zone_record'],
        'GET_ZONE_RECORDS' => [2, 'ZoneEdit', 'fetchzone'],
    ];

    private string $contentType = "Content-Type: application/x-www-form-urlencoded";

    public function __construct(array $params)
    {
        $params['contentType'] = $this->contentType;
        $params['API_PORT'] = CpanelConnection::getPort($params);
        $params['API_URL'] = CpanelConnection::getUrl($params) . '/';
        $params['debug'] = 'on';
        parent::__construct($params);
    }

    /**
     *
     * @param string $type (CNAME,A,TXT)
     * @return object
     * @throws DNSException
     */
    public function createDNSRecord(string $domain, string $name, string $value, string $type)
    {
        $args = [
            'domain' => $domain,
            'type' => $type,
            'name' => $name,
        ];

        $nameValue = substr($name,  0,-(strlen($domain)+1));

        if($type == "A" || $type == "AAAA") {
            $args['address'] = $value;
        } elseif($type == "CNAME") {
            $args['name'] = $nameValue;
            $args['cname'] = $value;
        } elseif ($type == "TXT") {
            $args['name'] = $nameValue ?: $domain . '.';
            $args['txtdata'] = $value;
        }

        try {
            $response = $this->url([$this->getUri('ADD_ZONE_RECORD')], false, true)->request('POST', $args);
        } catch (DNSException $ex) {
            throw new DNSException($ex->getMessage());
        }

        if (isset($response->cpanelresult->data[0]->result->status) && $response->cpanelresult->data[0]->result->status == 0) {
            throw new DNSException($response->cpanelresult->data[0]->result->statusmsg);
        }

        return $response->cpanelresult->data[0]->result->statusmsg;
    }

    public function getDNSRecord($domain)
    {
        $records = [];
        $args = [
            'domain' => $domain,
            'customonly' => 1,
        ];

        try {
            $response = $this->url([$this->getUri('GET_ZONE_RECORDS')], false, true)->request('POST', $args);
        } catch (DNSException $ex) {
            throw new DNSException($ex->getMessage());
        }

        if(isset($response->cpanelresult->data[0]->status) && $response->cpanelresult->data[0]->status == 0) {
            throw new DNSException($response->cpanelresult->data[0]->statusmsg);
        }

        foreach ($response->cpanelresult->data[0]->record as $record) {
            $name = (str_ends_with($record->name, ".")) ? substr($record->name, 0, -1) : $record->name;
            $records[] = [
                'type' => $record->type,
                'name' => $name,
                'content' => $record->record
            ];
        }
        return $records;
    }

    private function getUri(string $function): string
    {
        return CpanelConnection::getUri($this->params, ...$this->functions[$function]);
    }

    protected function setAuth()
    {
        array_unshift(
            $this->options[CURLOPT_HTTPHEADER],
            'Authorization: ' . CpanelConnection::getAuthorization($this->params)
        );
    }

    /**
     * @throws DNSException
     */
    protected function parseResponse(string $response)
    {
        $result = json_decode($response);
        if (!is_object($result)) {
            // For example the login page
            throw new DNSException('Unexpected response from cPanel');
        }
        if (isset($result->metadata->result) && !$result->metadata->result) {
            throw new DNSException($result->metadata->reason ?? 'WHM returned an error');
        }
        if (isset($result->cpanelresult, $result->cpanelresult->error)) {
            if (isset($result->cpanelresult->data->reason)) {
                throw new DNSException($result->cpanelresult->data->reason);
            } else {
                throw new DNSException($result->cpanelresult->error);
            }
        }
        return $result;
    }
}
