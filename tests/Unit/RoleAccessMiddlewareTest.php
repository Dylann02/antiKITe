<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Middleware\AdminAccessMiddleware;
use App\Middleware\AuthMiddleware;
use App\Middleware\ManagerAccessMiddleware;
use App\Middleware\PanierAccessMiddleware;
use App\Middleware\UserAccessMiddleware;
use flight\Engine;
use flight\Session;
use PHPUnit\Framework\TestCase;

class RoleAccessMiddlewareTest extends TestCase
{
    /**
     * @dataProvider restrictedRoleProvider
     * @param class-string<AuthMiddleware> $middlewareClass
     */
    public function testRoleSpecificRoutesRejectOtherRoles(string $middlewareClass, string $role): void
    {
        $session = $this->createSession(['role' => $role]);
        $app = $this->createApp();
        $app->expects($this->once())->method('halt')->with(403, 'Accès interdit pour ce rôle.');

        $middleware = new $middlewareClass($app, $session);
        $this->assertFalse($middleware->before([]));
    }

    public function testPanierRouteAllowsUtilisateur(): void
    {
        $session = $this->createSession(['role' => 'utilisateur']);
        $app = $this->createApp();
        $middleware = new PanierAccessMiddleware($app, $session);

        $this->assertTrue($middleware->before([]));
    }

    public function testProfileRouteAllowsUtilisateur(): void
    {
        $session = $this->createSession(['role' => 'utilisateur']);
        $app = $this->createApp();
        $middleware = new UserAccessMiddleware($app, $session);

        $this->assertTrue($middleware->before([]));
    }

    /**
     * @return array<int, array{class-string<AuthMiddleware>, string}>
     */
    public static function restrictedRoleProvider(): array
    {
        return [
            [PanierAccessMiddleware::class, 'visiteur'],
            [UserAccessMiddleware::class, 'admin'],
            [UserAccessMiddleware::class, 'gestionnaire'],
            [UserAccessMiddleware::class, 'visiteur'],
            [ManagerAccessMiddleware::class, 'admin'],
            [AdminAccessMiddleware::class, 'gestionnaire'],
        ];
    }

    /**
     * @param mixed $identity
     */
    private function createSession($identity): Session
    {
        $session = $this->getMockBuilder(Session::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get'])
            ->getMock();
        $session->method('get')->with('auth_user')->willReturn($identity);

        return $session;
    }

    /**
     * @return Engine&\PHPUnit\Framework\MockObject\MockObject
     */
    private function createApp(): Engine
    {
        return $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['redirect', 'halt'])
            ->getMock();
    }
}
