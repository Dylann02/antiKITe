<?php

declare(strict_types=1);

namespace App\Model;

use PDO;
use RuntimeException;

class UserModel
{
    /** @var PDO */
    private $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * @return array{id:int,name:string,email:string,role:string}|null
     */
    public function authenticate(string $email, string $password): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT users.id, users.nom, users.prenom, users.email, users.password_hash, role.libelle
             FROM users
             INNER JOIN role ON role.id = users.role_id
             WHERE LOWER(users.email) = :email
             LIMIT 1'
        );
        $stmt->execute(['email' => strtolower(trim($email))]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!is_array($user) || !password_verify($password, (string) $user['password_hash'])) {
            return null;
        }

        return [
            'id' => (int) $user['id'],
            'name' => trim((string) $user['prenom'] . ' ' . (string) $user['nom']),
            'email' => (string) $user['email'],
            'role' => (string) $user['libelle'],
        ];
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function findAll(): array
    {
        $stmt = $this->db->query(
            'SELECT id, nom, prenom, email, telephone, role_id, created_at FROM users ORDER BY id'
        );
        if ($stmt === false) {
            throw new RuntimeException('Impossible de charger les utilisateurs.');
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<string,mixed>|false
     */
    public function findById(int $id)
    {
        $stmt = $this->db->prepare(
            'SELECT id, nom, prenom, email, telephone, role_id, created_at FROM users WHERE id = :id'
        );
        $stmt->execute(['id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
}
