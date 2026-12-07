<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\AuthService;
use flight\database\SimplePdo;
use PDO;
use PHPUnit\Framework\TestCase;

class AuthServiceTest extends TestCase
{
    /** @var SimplePdo */
    private $db;

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $sql = file_get_contents(dirname(__DIR__, 2) . '/script.sql');
        self::assertNotFalse($sql, 'Unable to load the application SQL schema.');
        $this->db->exec($sql);
    }

    public function testAuthenticateReturnsIdentityAndAssignedRole(): void
    {
        $auth = new AuthService($this->db);

        $this->assertSame([
            'id' => 3,
            'name' => 'Compte Gestionnaire',
            'email' => 'gestionnaire@example.test',
            'role' => 'gestionnaire',
        ], $auth->authenticate(' GESTIONNAIRE@example.test ', 'test'));
    }

    public function testAuthenticateRejectsUnknownEmailAndWrongPassword(): void
    {
        $auth = new AuthService($this->db);

        $this->assertNull($auth->authenticate('missing@example.test', 'test'));
        $this->assertNull($auth->authenticate('gestionnaire@example.test', 'incorrect'));
    }
}
