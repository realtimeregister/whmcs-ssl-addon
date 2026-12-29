<?php

declare(strict_types=1);

namespace AddonModule\RealtimeRegisterSsl\eServices\ManagementPanel\Client;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use AddonModule\RealtimeRegisterSsl\addonLibs\exceptions\DeployException;
use AddonModule\RealtimeRegisterSsl\eServices\ManagementPanel\Api\Panel\Client\Debug;
use AddonModule\RealtimeRegisterSsl\eServices\ManagementPanel\Api\Panel\Client\LogSanitizer;
use AddonModule\RealtimeRegisterSsl\eServices\ManagementPanel\Api\Panel\PanelTls;

/**
 * Class Client
 */
class Client extends AbstractClient
{
    /**
     * @var \GuzzleHttp\Client
     */
    protected $client;

    /**
     * Client constructor.
     * @param array $args
     */
    public function __construct(array $args = [])
    {
        $this->args = $args;
        $this->version = "2.0.0";

        $this->client = new \GuzzleHttp\Client([
            'base_uri' => $this->getBaseUrl(),
            'headers' => [
                'User-Agent' => $this->getUserAgent()
            ],
            'verify' => PanelTls::shouldVerify($this->args)
        ]);
    }


    /**
     * @return string The value for the Authorization header
     */
    protected function getAuthorization(): string
    {
        return 'Basic ' . base64_encode(implode(':', $this->getAuth()));
    }

    protected function parseResponse(string $response) {
        return json_decode($response, true);
    }

    /**
     * @return mixed
     * @throws DeployException
     */
    public function request(string $url, string $type = 'GET', array $options = [])
    {
        if (!array_key_exists('headers', $options)) {
            $options['headers'] = [];
        }

        $options['headers'] = array_merge(
            [
                'User-Agent' => $this->getUserAgent(),
                'Authorization' => $this->getAuthorization(),
            ],
            $options['headers']
        );

        try {
            $response = $this->client->request(strtoupper($type), $url, $options);
        } catch (GuzzleException $e) {
            if ($this->args['debug'] && $e instanceof RequestException && $e->getResponse()) {
                new Debug($this->getBaseUrl() . $url, $type, $options['headers'], $e->getResponse(), $options);
            }
            // Not chained on purpose: the original exception contains the url and the request, with all its credentials
            throw new DeployException($this->getErrorMessage($e));
        }

        if ($this->args['debug']) {
            new Debug($this->getBaseUrl() . $url, $type, $options['headers'], $response, $options);
        }

        return $this->parseResponse((string) $response->getBody());
    }

    /**
     * Get the explanation of the panel from the body of a failed request, if there is any
     */
    protected function getErrorReason(string $body): ?string
    {
        return null;
    }

    /**
     * Describe the error without the url and request, the message is logged and shown to clients
     */
    private function getErrorMessage(GuzzleException $e): string
    {
        if ($e instanceof RequestException && $e->getResponse()) {
            $message = sprintf(
                'Hosting panel returned HTTP %d %s',
                $e->getResponse()->getStatusCode(),
                $e->getResponse()->getReasonPhrase()
            );
            $reason = $this->getErrorReason((string)$e->getResponse()->getBody());

            // The message is shown as HTML
            return $reason ? $message . ': ' . strip_tags(LogSanitizer::privateKeys($reason)) : $message;
        }

        if ($e instanceof RequestException || $e instanceof ConnectException) {
            $error = $e->getHandlerContext()['error'] ?? '';
            if ($error !== '') {
                return $error;
            }
        }

        return 'The request to the hosting panel failed';
    }
}
