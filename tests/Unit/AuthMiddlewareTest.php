<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Middleware\AuthMiddleware;
use flight\Engine;
use flight\Session;
use PDO;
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

        $middleware = new AuthMiddleware($app, $session, $this->createDatabase());
        $this->assertFalse($middleware->before([]));
    }

    public function testRoleOutsideAllowedListIsForbidden(): void
    {
        $session = $this->createSession(['id' => 1, 'role' => 'inconnu']);
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['redirect', 'halt'])
            ->getMock();
        $app->expects($this->never())->method('redirect');
        $app->expects($this->once())->method('halt')->with(403, 'Accès interdit pour ce rôle.');

        $middleware = new AuthMiddleware($app, $session, $this->createDatabase('inconnu'));
        $this->assertFalse($middleware->before([]));
    }

    public function testRoleInAllowedListCanAccessRoute(): void
    {
        $session = $this->createSession(['id' => 1, 'role' => 'admin']);
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['redirect', 'halt'])
            ->getMock();
        $app->expects($this->never())->method('redirect');
        $app->expects($this->never())->method('halt');

        $middleware = new AuthMiddleware($app, $session, $this->createDatabase('admin'));
        $this->assertTrue($middleware->before([]));
    }

    /**
     * @param mixed $identity
     */
    private function createSession($identity): Session
    {
        $session = $this->getMockBuilder(Session::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get', 'set', 'delete'])
            ->getMock();
        $session->method('get')->with('auth_user')->willReturn($identity);
        $session->method('set')->willReturnSelf();
        $session->method('delete')->willReturnSelf();

        return $session;
    }

    private function createDatabase(string $role = 'utilisateur'): PDO
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec(
            'CREATE TABLE role (id INTEGER PRIMARY KEY, libelle TEXT NOT NULL);
             CREATE TABLE users (id INTEGER PRIMARY KEY, role_id INTEGER NOT NULL);'
        );
        $db->prepare('INSERT INTO role (id, libelle) VALUES (1, :role)')
            ->execute(['role' => $role]);
        $db->exec('INSERT INTO users (id, role_id) VALUES (1, 1)');

        return $db;
    }
}
