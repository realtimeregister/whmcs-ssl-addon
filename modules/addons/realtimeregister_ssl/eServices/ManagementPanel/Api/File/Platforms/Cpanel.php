<?php

declare(strict_types=1);

namespace AddonModule\RealtimeRegisterSsl\eServices\ManagementPanel\Api\File\Platforms;

use AddonModule\RealtimeRegisterSsl\eServices\ManagementPanel\Api\File\Client;
use AddonModule\RealtimeRegisterSsl\eServices\ManagementPanel\Api\File\Exceptions\FileException;
use AddonModule\RealtimeRegisterSsl\eServices\ManagementPanel\Api\Panel\CpanelConnection;

class Cpanel extends Client implements PlatformInterface
{
    private array $functions = [
        'save_file_content' => [2, 'Fileman', 'savefile'],
        'make_dir' => [2, 'Fileman', 'mkdir'],
        'search_list' => [2, 'Fileman', 'listfiles'],
        'get_file_content' => [3, 'Fileman', 'get_file_content'],
        'get_dir' => [2, 'DomainLookup', 'getdocroots'],
    ];

    /**
     *
     * @var string
     */
    private $contentType = "Content-Type: application/x-www-form-urlencoded";

    public function __construct(array $params)
    {
        $params['contentType'] = $this->contentType;
        $params['API_PORT'] = CpanelConnection::getPort($params);
        $params['API_URL'] = CpanelConnection::getUrl($params) . '/';
        $params['debug'] = 'on';
        parent::__construct($params);
    }

    /**
     * @param array $file [name,content]
     * @param string $dir
     * @return mixed
     * @throws FileException
     */
    public function uploadFile($file, $dir)
    {
        $args = [
            'dir' => str_replace('//', '/', $this->getMainDir() . $dir),
            'filename' => $file['name'],
            'content' => $file['content']
        ];

        try {
            $response = $this->url([$this->getUri('save_file_content')], false, true)->request('POST', $args);
        } catch (FileException $ex) {
            if (strpos($ex->getMessage(), "The file “” does not exist") !== false) {
                return $this->makeFileWithPath($file, $dir);
            } else {
                throw new FileException($ex->getMessage());
            }
        }

        if (isset($response->cpanelresult->error)) {
            throw new FileException($response->cpanelresult->error);
        }

        return "success";
    }

    private function makeFileWithPath($file, $dir)
    {
        $this->makePath($dir);
        return $this->uploadFile($file, $dir);
    }

    private function makePath(string $dir): void
    {
        $mainDir = "";
        $dirSplit = explode('/', $dir);

        foreach ($dirSplit as $subDir) {
            if ($subDir == "") {
                continue;
            }
            try {
                $this->makeDir($subDir, $mainDir);
            } catch (FileException $e) {
            }
            $mainDir .= ($mainDir == "" ? "" : "/") . $subDir;
        }
    }

    /**
     * @throws FileException
     */
    public function makeDir(string $name, string $dir): string
    {
        $args = [
            'path' => $this->getMainDir() . $dir,
            'name' => $name
        ];
        try {
            $response = $this->url([$this->getUri('make_dir')], false, true)->request('POST', $args);
        } catch (FileException $ex) {
            throw new FileException($ex->getMessage());
        }

        if (isset($response->cpanelresult->error)) {
            throw new FileException($response->cpanelresult->error);
        }

        return "success";
    }

    /**
     * @param string $file
     * @return mixed
     * @throws FileException
     */
    public function getFile($file, string $dir)
    {
        $args = [
            'dir' => $this->getMainDir() . $dir,
            'file' => $file['name'],
        ];

        try {
            $response = $this->url([$this->getUri('get_file_content')], false, true)->request('POST', $args);
        } catch (FileException $ex) {
            throw new FileException($ex->getMessage());
        }
        if (!empty($response->result->errors)) {
            $error = $response->result->errors[0];
            if (str_contains($error, "does not exist for the account")) {
                return false;
            }
            throw $error;
        }

        return ['content' => $response->result->data->content];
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
     * @param mixed $response
     * @return mixed
     * @throws FileException
     */
    protected function parseResponse($response)
    {
        $result = json_decode($response);
        if (!is_object($result)) {
            // For example the login page
            throw new FileException('Unexpected response from cPanel');
        }
        if (isset($result->metadata->result) && !$result->metadata->result) {
            throw new FileException($result->metadata->reason ?? 'WHM returned an error');
        }
        if (isset($result->cpanelresult) && isset($result->cpanelresult->error)) {
            if (isset($result->cpanelresult->data->reason)) {
                throw new FileException($result->cpanelresult->data->reason);
            } else {
                throw new FileException($result->cpanelresult->error);
            }
        }

        return $result;
    }

    private function getMainDir(): string
    {
        $response = $this->url([$this->getUri('get_dir')], false, true)->request();

        foreach ($response->cpanelresult->data as $result) {
            if ($result->domain === $this->params['domain']) {
                return $result->docroot . '/';
            }
        }

        return "/home/" . $this->params['API_USER'] . "/public_html/";
    }
}
