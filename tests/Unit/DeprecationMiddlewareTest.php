<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Api\DeprecationMiddleware;
use App\Utils\Config;
use flight\Engine;
use flight\net\Request;
use flight\net\Response;
use flight\util\Collection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class DeprecationMiddlewareTest extends TestCase
{
    /**
     * @return array<int,array<int,string>>
     */
    public function provideUrls(): array
    {
        return [
            ['/api/v1/commandes'],
            ['/api/v1/commandes/12'],
        ];
    }

    /**
     * @dataProvider provideUrls
     */
    public function testDeprecatedV1RoutesAdvertiseDeprecationSunsetAndSuccessor(string $url): void
    {
        $headers = [];
        $response = $this->createResponse($headers);
        $app = $this->createApp($url, $response);

        $this->newMiddleware($app, $this->createConfig())->before([]);

        $this->assertSame([
            ['Deprecation', 'true'],
            ['Sunset', 'Wed, 30 Jun 2027 23:59:59 GMT'],
            ['Link', '</api/v2/commandes>; rel="successor-version"'],
        ], $headers);
    }

    public function testUndeprecatedVersionsDoNotAdvertiseRetirement(): void
    {
        foreach (['/api/v2/commandes', '/catalogue', '/api/v9/commandes'] as $url) {
            $headers = [];
            $response = $this->createResponse($headers);
            $response->expects($this->never())->method('header');
            $app = $this->createApp($url, $response);

            $this->newMiddleware($app, $this->createConfig())->before([]);
        }
    }

    public function testInvalidSunsetDateStillAdvertisesDeprecationAndSuccessor(): void
    {
        $headers = [];
        $response = $this->createResponse($headers);
        $app = $this->createApp('/api/v1/commandes', $response);
        $config = new Config([
            'api' => [
                'deprecated_versions' => ['v1' => 'not-a-date'],
                'successor_path' => '/api/v2/commandes',
            ],
        ]);

        $this->newMiddleware($app, $config)->before([]);

        $this->assertSame([
            ['Deprecation', 'true'],
            ['Link', '</api/v2/commandes>; rel="successor-version"'],
        ], $headers);
    }

    public function testSuccessorPathDefaultsToV2Commandes(): void
    {
        $headers = [];
        $response = $this->createResponse($headers);
        $app = $this->createApp('/api/v1/commandes', $response);
        $config = new Config([
            'api' => [
                'deprecated_versions' => ['v1' => '2027-06-30 23:59:59'],
            ],
        ]);

        $this->newMiddleware($app, $config)->before([]);

        $this->assertContains(
            ['Link', '</api/v2/commandes>; rel="successor-version"'],
            $headers
        );
    }

    private function newMiddleware(Engine $app, Config $config): DeprecationMiddleware
    {
        return new DeprecationMiddleware($app, $config);
    }

    private function createConfig(): Config
    {
        return new Config([
            'api' => [
                'deprecated_versions' => ['v1' => '2027-06-30 23:59:59'],
                'successor_path' => '/api/v2/commandes',
            ],
        ]);
    }

    /**
     * @param array<int,array<int,string>> $headers
     * @return Response&MockObject
     */
    private function createResponse(array &$headers): Response
    {
        $response = $this->getMockBuilder(Response::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['header'])
            ->getMock();
        $response->method('header')->willReturnCallback(
            static function (string $name, string $value) use (&$headers, $response): Response {
                $headers[] = [$name, $value];

                return $response;
            }
        );

        return $response;
    }

    /**
     * @return Engine&MockObject
     */
    private function createApp(string $url, Response $response): Engine
    {
        $request = new Request([
            'url' => $url,
            'base' => '/',
            'method' => 'GET',
            'referrer' => '',
            'ip' => '127.0.0.1',
            'ajax' => false,
            'scheme' => 'http',
            'user_agent' => '',
            'type' => '',
            'length' => 0,
            'query' => new Collection(),
            'data' => new Collection(),
            'cookies' => new Collection(),
            'files' => new Collection(),
            'secure' => false,
            'accept' => '',
            'proxy_ip' => '',
            'host' => 'localhost',
            'servername' => 'localhost',
        ]);

        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'response'])
            ->getMock();
        $app->method('request')->willReturn($request);
        $app->method('response')->willReturn($response);

        return $app;
    }
}
