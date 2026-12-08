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
        $this->db->exec(
            'CREATE TABLE role (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                libelle TEXT NOT NULL UNIQUE,
                description TEXT
            )'
        );
        $this->db->exec(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nom TEXT NOT NULL,
                prenom TEXT NOT NULL,
                email TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                role_id INTEGER NOT NULL
            )'
        );
        $this->db->runQuery('INSERT INTO role (id, libelle) VALUES (?, ?)', [1, 'gestionnaire']);
        $this->db->runQuery(
            'INSERT INTO users (id, nom, prenom, email, password_hash, role_id) VALUES (?, ?, ?, ?, ?, ?)',
            [3, 'Gestionnaire', 'Compte', 'gestionnaire@example.test', password_hash('test', PASSWORD_DEFAULT), 1]
        );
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
