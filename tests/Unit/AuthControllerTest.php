<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\AuthController;
use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use flight\util\Collection;
use PDO;
use PDOStatement;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class AuthControllerTest extends TestCase
{
    /**
     * @dataProvider roleRedirectProvider
     */
    public function testValidLoginRegeneratesSessionAndRedirectsByRole(string $role, string $redirect): void
    {
        $request = new \stdClass();
        $request->data = new Collection([
            'email' => $role . '@example.test',
            'password' => 'test',
            'csrf_token' => 'valid-token',
        ]);
        $app = $this->createApp($request);
        $session = $this->createMock(Session::class);
        $session->expects($this->once())->method('get')->with('csrf_token')->willReturn('valid-token');
        $session->expects($this->once())->method('regenerate')->with(true)->willReturnSelf();
        $session->expects($this->exactly(2))
            ->method('set')
            ->willReturnCallback(function (string $key, $value) use ($session, $role) {
                if ($key === 'auth_user') {
                    $this->assertIsArray($value);
                    $this->assertSame($role, $value['role'] ?? null);
                } elseif ($key !== 'csrf_token' || !is_string($value)) {
                    $this->fail('Unexpected session value.');
                }

                return $session;
            });

        $app->expects($this->once())->method('redirect')->with($redirect);

        $controller = new AuthController($app, $session, $this->createDatabase($role), $this->createConfig());
        $controller->login();
    }

    /**
     * @return array<int, array{string, string}>
     */
    public static function roleRedirectProvider(): array
    {
        return [
            ['visiteur', '/catalogue'],
            ['utilisateur', '/panier'],
            ['gestionnaire', '/gestionnaire'],
            ['admin', '/admin'],
        ];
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

        $controller = new AuthController($app, $session, $this->createDatabase(), $this->createConfig());
        $controller->login();
    }

    public function testFailedLoginIsAuditedWithoutPersistingCredentials(): void
    {
        $request = new \stdClass();
        $request->data = new Collection([
            'email' => 'admin@example.test',
            'password' => 'not-the-password',
            'csrf_token' => 'valid-token',
        ]);
        $app = $this->createApp($request);
        $app->expects($this->once())
            ->method('render')
            ->with('auth/login', $this->callback(static function (array $data): bool {
                return $data['error'] === 'Identifiant ou mot de passe incorrect.';
            }));
        $session = $this->createMock(Session::class);
        $session->method('get')->willReturnCallback(static function (string $key) {
            return $key === 'csrf_token' ? 'valid-token' : null;
        });
        $db = $this->createDatabase();

        (new AuthController($app, $session, $db, $this->createConfig()))->login();

        $entryStatement = $db->query('SELECT action, target_user_id FROM audit_log');
        $this->assertInstanceOf(PDOStatement::class, $entryStatement);
        $entry = $entryStatement->fetch(PDO::FETCH_ASSOC);
        $this->assertSame(['action' => 'login_failed', 'target_user_id' => 1], $entry);
        $storedStatement = $db->query('SELECT * FROM audit_log');
        $this->assertInstanceOf(PDOStatement::class, $storedStatement);
        $storedValues = $storedStatement->fetch(PDO::FETCH_ASSOC);
        $this->assertIsArray($storedValues);
        $this->assertStringNotContainsString('not-the-password', json_encode($storedValues) ?: '');
        $this->assertStringNotContainsString('admin@example.test', json_encode($storedValues) ?: '');
    }

    public function testRegistrationCreatesUserRoleSessionAndRedirectsToBasket(): void
    {
        $request = new \stdClass();
        $request->data = new Collection([
            'prenom' => 'Nina',
            'nom' => 'Martin',
            'email' => 'Nina@Example.test',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'role' => 'admin',
            'csrf_token' => 'valid-token',
        ]);
        $app = $this->createApp($request);
        $session = $this->createMock(Session::class);
        $session->expects($this->once())->method('get')->with('csrf_token')->willReturn('valid-token');
        $session->expects($this->once())->method('regenerate')->with(true)->willReturnSelf();
        $session->expects($this->exactly(2))
            ->method('set')
            ->willReturnCallback(function (string $key, $value) use ($session): Session {
                if ($key === 'auth_user') {
                    $this->assertSame('utilisateur', $value['role'] ?? null);
                    $this->assertSame('nina@example.test', $value['email'] ?? null);
                } elseif ($key !== 'csrf_token' || !is_string($value)) {
                    $this->fail('Unexpected session value.');
                }

                return $session;
            });
        $app->expects($this->once())->method('redirect')->with('/panier');

        $db = $this->createDatabase();
        $controller = new AuthController($app, $session, $db, $this->createConfig());
        $controller->register();

        $user = (new \App\Model\UserModel($db))->authenticate('nina@example.test', 'secret123');
        $this->assertNotNull($user);
        $this->assertSame('utilisateur', $user['role']);
    }

    public function testRegistrationRejectsMismatchedPasswordsWithoutCreatingUser(): void
    {
        $request = new \stdClass();
        $request->data = new Collection([
            'prenom' => 'Nina',
            'nom' => 'Martin',
            'email' => 'nina@example.test',
            'password' => 'secret123',
            'password_confirmation' => 'different123',
            'csrf_token' => 'valid-token',
        ]);
        $app = $this->createApp($request);
        $app->expects($this->once())
            ->method('render')
            ->with('auth/register', $this->callback(static function (array $data): bool {
                return $data['error'] === 'Les mots de passe ne correspondent pas.';
            }));
        $session = $this->createMock(Session::class);
        $session->method('get')->willReturnCallback(static function (string $key) {
            return $key === 'csrf_token' ? 'valid-token' : null;
        });
        $session->expects($this->never())->method('regenerate');
        $db = $this->createDatabase();

        (new AuthController($app, $session, $db, $this->createConfig()))->register();

        $count = $db->query('SELECT COUNT(*) FROM users');
        $this->assertInstanceOf(PDOStatement::class, $count);
        $this->assertSame(1, (int) $count->fetchColumn());
    }

    public function testRegistrationRejectsInvalidCsrfToken(): void
    {
        $request = new \stdClass();
        $request->data = new Collection([
            'prenom' => 'Nina',
            'nom' => 'Martin',
            'email' => 'nina@example.test',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'csrf_token' => 'wrong-token',
        ]);
        $app = $this->createApp($request);
        $app->expects($this->once())->method('halt')->with(400, 'Jeton de sécurité invalide.');
        $app->expects($this->never())->method('render');
        $session = $this->createMock(Session::class);
        $session->expects($this->once())->method('get')->with('csrf_token')->willReturn('valid-token');
        $session->expects($this->never())->method('regenerate');
        $db = $this->createDatabase();

        (new AuthController($app, $session, $db, $this->createConfig()))->register();

        $count = $db->query('SELECT COUNT(*) FROM users');
        $this->assertInstanceOf(PDOStatement::class, $count);
        $this->assertSame(1, (int) $count->fetchColumn());
    }

    public function testLogoutRegeneratesSessionAndRedirectsToLogin(): void
    {
        $request = new \stdClass();
        $request->data = new Collection(['csrf_token' => 'valid-token']);
        $app = $this->createApp($request);
        $app->expects($this->once())->method('redirect')->with('/login');

        $session = $this->createMock(Session::class);
        $session->expects($this->once())->method('get')->with('csrf_token')->willReturn('valid-token');
        $session->expects($this->once())->method('delete')->with('auth_user')->willReturnSelf();
        $session->expects($this->once())->method('regenerate')->with(true)->willReturnSelf();
        $session->expects($this->once())
            ->method('set')
            ->with('csrf_token', $this->callback('is_string'))
            ->willReturnSelf();

        $controller = new AuthController($app, $session, $this->createDatabase(), $this->createConfig());
        $controller->logout();
    }

    /**
     * @dataProvider demoCredentialVisibilityProvider
     */
    public function testDemoCredentialsAreOnlyEnabledInDevelopmentWithDebug(
        string $environment,
        bool $debug,
        bool $expectedVisibility
    ): void {
        $app = $this->createApp();
        $app->expects($this->once())
            ->method('render')
            ->with('auth/login', $this->callback(function (array $data) use ($expectedVisibility): bool {
                $this->assertSame($expectedVisibility, $data['showDemoCredentials']);
                return true;
            }));

        $session = $this->createMock(Session::class);
        $session->method('get')->willReturnMap([
            ['csrf_token', 'test-token'],
            ['auth_user', null],
        ]);
        $config = new Config([
            'app' => [
                'base_url' => '/',
                'env' => $environment,
                'debug' => $debug,
            ],
        ]);

        $controller = new AuthController($app, $session, $this->createDatabase(), $config);
        $controller->showLogin();
    }

    /**
     * @return array<int, array{string, bool, bool}>
     */
    public static function demoCredentialVisibilityProvider(): array
    {
        return [
            ['development', true, true],
            ['development', false, false],
            ['production', true, false],
        ];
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

    private function createDatabase(string $role = 'admin'): SimplePdo
    {
        $db = new SimplePdo('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $db->exec('CREATE TABLE role (id INTEGER PRIMARY KEY, libelle TEXT NOT NULL)');
        $db->exec(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY,
                nom TEXT NOT NULL,
                prenom TEXT NOT NULL,
                email TEXT NOT NULL,
                password_hash TEXT NOT NULL,
                role_id INTEGER NOT NULL
            )'
        );
        $db->exec(
            'CREATE TABLE audit_log (
                id INTEGER PRIMARY KEY,
                action TEXT NOT NULL,
                actor_user_id INTEGER,
                target_user_id INTEGER,
                product_id INTEGER,
                product_name TEXT,
                old_role TEXT,
                new_role TEXT,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );
        $db->runQuery('INSERT INTO role (id, libelle) VALUES (?, ?)', [1, $role]);
        $db->runQuery('INSERT INTO role (id, libelle) VALUES (?, ?)', [2, 'utilisateur']);
        $db->runQuery(
            'INSERT INTO users (id, nom, prenom, email, password_hash, role_id) VALUES (?, ?, ?, ?, ?, ?)',
            [1, ucfirst($role), 'Compte', $role . '@example.test', password_hash('test', PASSWORD_DEFAULT), 1]
        );

        return $db;
    }

    private function createConfig(): Config
    {
        return new Config(['app' => ['base_url' => '/']]);
    }
}
