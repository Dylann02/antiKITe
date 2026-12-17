<?php

declare(strict_types=1);

namespace App\Api;

use App\Utils\Config;
use flight\Engine;

class DeprecationMiddleware
{
    private const SUNSET_FORMAT = 'D, d M Y H:i:s';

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

        $version = $matches[1];
        $deprecatedVersions = $this->config->get('api.deprecated_versions', []);
        if (!is_array($deprecatedVersions)) {
            return;
        }

        $sunsetDate = $deprecatedVersions[$version] ?? null;
        $successorPath = $this->config->get('api.successor_path', '');
        if (!is_string($sunsetDate) || $sunsetDate === '') {
            // Version non dépréciée : aucun en-tête de retrait.
            return;
        }
        if (!is_string($successorPath) || $successorPath === '') {
            $successorPath = '/api/v2/commandes';
        }

        $response = $this->app->response();
        $response->header('Deprecation', 'true');
        $timestamp = strtotime($sunsetDate);
        if ($timestamp !== false) {
            $response->header('Sunset', gmdate(self::SUNSET_FORMAT, $timestamp) . ' GMT');
        }
        $response->header(
            'Link',
            '<' . $successorPath . '>; rel="successor-version"'
        );
    }
}
