<?php

declare(strict_types=1);

namespace App\Api;

use App\Utils\Config;
use flight\Engine;

class DeprecationMiddleware
{
    /** @var Engine */
    private $app;

    /** @var Config */
    private $config;

    public function __construct(Engine $app, Config $config)
    {
        $this->app = $app;
        $this->config = $config;
    }

    /**
     * @param array<string,mixed> $params
     */
    public function before(array $params): void
    {
        $url = (string) $this->app->request()->url;
        if (preg_match('#^/api/(v[0-9]+)(?:/|$)#', $url, $matches) !== 1) {
            return;
        }

        $deprecatedVersions = $this->config->get('api.deprecated_versions', []);
        if (!is_array($deprecatedVersions)) {
            return;
        }

        $deprecationDate = $deprecatedVersions[$matches[1]] ?? null;
        if (!is_string($deprecationDate) || $deprecationDate === '') {
            return;
        }

        $timestamp = strtotime($deprecationDate);
        if ($timestamp === false) {
            return;
        }

        $this->app->response()->header('Deprecation', '@' . $timestamp);
        $this->app->response()->header(
            'Sunset',
            gmdate('D, d M Y H:i:s', $timestamp) . ' GMT'
        );
    }
}
