<?php

declare(strict_types=1);

namespace App\Utils;

use flight\database\SimplePdo;

final class AuthService
{
    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /**
     * @return array{id:int, name:string, email:string, role:string}|null
     */
    public function authenticate(string $email, string $password): ?array
    {
        $user = $this->db->fetchRow(
            'SELECT users.id, users.nom, users.prenom, users.email, users.password, roles.name AS role
             FROM users
             INNER JOIN roles ON roles.id = users.role_id
             WHERE users.email = ?',
            [strtolower(trim($email))]
        );

        if ($user === null) {
            return null;
        }

        $data = $user->getData();
        if (!isset($data['password'], $data['id'], $data['email'], $data['role'])) {
            return null;
        }

        if (!is_string($data['password']) || !password_verify($password, $data['password'])) {
            return null;
        }

        return [
            'id' => (int) $data['id'],
            'name' => trim((string) ($data['prenom'] ?? '') . ' ' . (string) ($data['nom'] ?? '')),
            'email' => (string) $data['email'],
            'role' => (string) $data['role'],
        ];
    }
}
