<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\AuthController;
use App\Utils\AuthService;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use flight\util\Collection;
use PDO;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class AuthControllerTest extends TestCase
{
    public function testValidLoginRegeneratesSessionAndRedirectsByRole(): void
    {
        $request = new \stdClass();
        $request->data = new Collection([
            'email' => 'admin@example.test',
            'password' => 'test',
            'csrf_token' => 'valid-token',
        ]);
        $app = $this->createApp($request);
        $session = $this->createMock(Session::class);
        $session->expects($this->once())->method('get')->with('csrf_token')->willReturn('valid-token');
        $session->expects($this->once())->method('regenerate')->with(true)->willReturnSelf();
        $session->expects($this->exactly(2))
            ->method('set')
            ->willReturnCallback(function (string $key, $value) use ($session) {
                if ($key === 'auth_user') {
                    $this->assertIsArray($value);
                    $this->assertSame('admin', $value['role'] ?? null);
                } elseif ($key !== 'csrf_token' || !is_string($value)) {
                    $this->fail('Unexpected session value.');
                }

                return $session;
            });

        $app->expects($this->once())->method('redirect')->with('/posts');

        $controller = new AuthController($app, $session, $this->createAuthService());
        $controller->login();
    }

    public function testInvalidCsrfTokenDoesNotAttemptAuthentication(): void
    {
        $request = new \stdClass();
        $request->data = new Collection([
            'email' => 'admin@example.test',
            'password' => 'test',
            'csrf_token' => 'wrong-token',
        ]);
        $app = $this->createApp($request);
        $app->expects($this->once())->method('halt')->with(400, 'Jeton de sécurité invalide.');

        $session = $this->createMock(Session::class);
        $session->expects($this->once())->method('get')->with('csrf_token')->willReturn('valid-token');
        $session->expects($this->never())->method('set');
        $session->expects($this->never())->method('regenerate');

        $controller = new AuthController($app, $session, $this->createAuthService());
        $controller->login();
    }

    /**
     * @param \stdClass|null $request
     * @return Engine&MockObject
     */
    private function createApp(?\stdClass $request = null): Engine
    {
        $request = $request ?? new \stdClass();
        if (!isset($request->data)) {
            $request->data = new Collection();
        }

        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'redirect', 'render', 'halt'])
            ->getMock();
        $app->method('request')->willReturn($request);

        return $app;
    }

    private function createAuthService(): AuthService
    {
        $db = new SimplePdo('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $db->exec('CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
        $db->exec(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY,
                nom TEXT NOT NULL,
                prenom TEXT NOT NULL,
                email TEXT NOT NULL,
                password TEXT NOT NULL,
                role_id INTEGER NOT NULL
            )'
        );
        $db->runQuery('INSERT INTO roles (id, name) VALUES (?, ?)', [1, 'admin']);
        $db->runQuery(
            'INSERT INTO users (id, nom, prenom, email, password, role_id) VALUES (?, ?, ?, ?, ?, ?)',
            [1, 'Admin', 'Compte', 'admin@example.test', password_hash('test', PASSWORD_DEFAULT), 1]
        );

        return new AuthService($db);
    }
}
