<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Middleware\AuthMiddleware;
use flight\Engine;
use flight\Session;
use PHPUnit\Framework\TestCase;

class AuthMiddlewareTest extends TestCase
{
    public function testUnauthenticatedRequestIsRedirectedToLogin(): void
    {
        $session = $this->createSession(null);
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['redirect', 'halt'])
            ->getMock();
        $app->expects($this->once())->method('redirect')->with('/login');
        $app->expects($this->never())->method('halt');

        $middleware = new AuthMiddleware($app, $session);
        $this->assertFalse($middleware->before([]));
    }

    public function testVisitorRoleCannotAccessPrivateRoutes(): void
    {
        $session = $this->createSession(['role' => 'visiteur']);
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['redirect', 'halt'])
            ->getMock();
        $app->expects($this->never())->method('redirect');
        $app->expects($this->once())->method('halt')->with(403, 'Accès réservé aux utilisateurs connectés.');

        $middleware = new AuthMiddleware($app, $session);
        $this->assertFalse($middleware->before([]));
    }

    public function testPrivateRolesAreAllowed(): void
    {
        $session = $this->createSession(['role' => 'admin']);
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['redirect', 'halt'])
            ->getMock();
        $app->expects($this->never())->method('redirect');
        $app->expects($this->never())->method('halt');

        $middleware = new AuthMiddleware($app, $session);
        $this->assertTrue($middleware->before([]));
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
}
