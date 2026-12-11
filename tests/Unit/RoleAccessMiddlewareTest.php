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
use PDO;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class RoleAccessMiddlewareTest extends TestCase
{
    /**
     * @dataProvider restrictedRoleProvider
     * @param class-string<AuthMiddleware> $middlewareClass
     */
    public function testRoleSpecificRoutesRejectOtherRoles(string $middlewareClass, string $role): void
    {
        $session = $this->createSession(['id' => 1, 'role' => $role]);
        $app = $this->createApp();
        $app->expects($this->once())->method('halt')->with(403, 'Accès interdit pour ce rôle.');

        $middleware = new $middlewareClass($app, $session, $this->createDatabase($role));
        $this->assertFalse($middleware->before([]));
    }

    public function testPanierRouteAllowsUtilisateur(): void
    {
        $session = $this->createSession(['id' => 1, 'role' => 'utilisateur']);
        $app = $this->createApp();
        $middleware = new PanierAccessMiddleware($app, $session, $this->createDatabase('utilisateur'));

        $this->assertTrue($middleware->before([]));
    }

    public function testProfileRouteAllowsUtilisateur(): void
    {
        $session = $this->createSession(['id' => 1, 'role' => 'utilisateur']);
        $app = $this->createApp();
        $middleware = new UserAccessMiddleware($app, $session, $this->createDatabase('utilisateur'));

        $this->assertTrue($middleware->before([]));
    }

    public function testAdminAccessRejectsStaleSessionAfterRoleWasChanged(): void
    {
        $session = $this->createSession(['id' => 1, 'role' => 'admin']);
        $session->expects($this->once())
            ->method('set')
            ->with('auth_user', $this->callback(static function (array $user): bool {
                return $user['role'] === 'utilisateur';
            }));
        $app = $this->createApp();
        $app->expects($this->once())->method('halt')->with(403, 'Accès interdit pour ce rôle.');

        $middleware = new AdminAccessMiddleware($app, $session, $this->createDatabase('utilisateur'));

        $this->assertFalse($middleware->before([]));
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
     * @return Session&MockObject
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

    private function createDatabase(string $role): PDO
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
