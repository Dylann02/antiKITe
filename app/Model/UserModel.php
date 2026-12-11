<?php

declare(strict_types=1);

namespace App\Model;

use Throwable;
use PDO;
use PDOException;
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

    public function createForRegistration(string $firstName, string $lastName, string $email, string $password): bool
    {
        $roleQuery = $this->db->prepare('SELECT id FROM role WHERE libelle = :role LIMIT 1');
        $roleQuery->execute(['role' => 'utilisateur']);
        $roleId = $roleQuery->fetchColumn();
        if ($roleId === false) {
            throw new RuntimeException('Le rôle utilisateur est introuvable.');
        }

        $existingUser = $this->db->prepare('SELECT 1 FROM users WHERE LOWER(email) = :email LIMIT 1');
        $existingUser->execute(['email' => strtolower($email)]);
        if ($existingUser->fetchColumn() !== false) {
            return false;
        }

        $stmt = $this->db->prepare(
            'INSERT INTO users (nom, prenom, email, password_hash, role_id)
             VALUES (:last_name, :first_name, :email, :password_hash, :role_id)'
        );
        try {
            $stmt->execute([
                'last_name' => $lastName,
                'first_name' => $firstName,
                'email' => strtolower($email),
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'role_id' => (int) $roleId,
            ]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000' || (int) ($e->errorInfo[1] ?? 0) === 19) {
                return false;
            }
            throw $e;
        }

        return true;
    }

    /**
     * @return array{id:int,nom:string,prenom:string,email:string,telephone:?string,created_at:?string}|null
     */
    public function findProfileById(int $userId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, nom, prenom, email, telephone, created_at FROM users WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $userId]);
        $profile = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($profile)) {
            return null;
        }

        return [
            'id' => (int) $profile['id'],
            'nom' => (string) $profile['nom'],
            'prenom' => (string) $profile['prenom'],
            'email' => (string) $profile['email'],
            'telephone' => $profile['telephone'] !== null ? (string) $profile['telephone'] : null,
            'created_at' => $profile['created_at'] !== null ? (string) $profile['created_at'] : null,
        ];
    }

    public function updateProfile(int $userId, string $firstName, string $lastName, string $email, ?string $phone): bool
    {
        $existingUser = $this->db->prepare(
            'SELECT 1 FROM users WHERE LOWER(email) = :email AND id <> :id LIMIT 1'
        );
        $existingUser->execute(['email' => strtolower($email), 'id' => $userId]);
        if ($existingUser->fetchColumn() !== false) {
            return false;
        }

        $stmt = $this->db->prepare(
            'UPDATE users SET prenom = :first_name, nom = :last_name,
                email = :email, telephone = :telephone
             WHERE id = :id'
        );
        try {
            $stmt->execute([
                'id' => $userId,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => strtolower($email),
                'telephone' => $phone,
            ]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000' || (int) ($e->errorInfo[1] ?? 0) === 19) {
                return false;
            }
            throw $e;
        }

        return true;
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function findAll(): array
    {
        $stmt = $this->db->query(
            'SELECT users.id, users.nom, users.prenom, users.email, users.telephone,
                users.role_id, role.libelle AS role, users.created_at
             FROM users
             INNER JOIN role ON role.id = users.role_id
             ORDER BY users.id'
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

    public function findRoleById(int $userId): ?string
    {
        $stmt = $this->db->prepare(
            'SELECT role.libelle
             FROM users INNER JOIN role ON role.id = users.role_id
             WHERE users.id = :id'
        );
        $stmt->execute(['id' => $userId]);
        $role = $stmt->fetchColumn();

        return $role === false ? null : (string) $role;
    }

    public function changeRole(int $targetUserId, int $newRoleId, int $actorUserId): bool
    {
        $this->db->beginTransaction();
        try {
            $currentRoleQuery = $this->db->prepare(
                'SELECT users.role_id, role.libelle
                 FROM users INNER JOIN role ON role.id = users.role_id
                 WHERE users.id = :id'
            );
            $currentRoleQuery->execute(['id' => $targetUserId]);
            $currentRole = $currentRoleQuery->fetch(PDO::FETCH_ASSOC);
            if (!is_array($currentRole)) {
                $this->db->commit();
                return false;
            }

            $newRoleQuery = $this->db->prepare('SELECT libelle FROM role WHERE id = :id');
            $newRoleQuery->execute(['id' => $newRoleId]);
            $newRole = $newRoleQuery->fetchColumn();
            if ($newRole === false) {
                throw new RuntimeException('Le rôle demandé est introuvable.');
            }

            if ((int) $currentRole['role_id'] === $newRoleId) {
                $this->db->commit();
                return false;
            }

            $update = $this->db->prepare('UPDATE users SET role_id = :role_id WHERE id = :id');
            $update->execute(['role_id' => $newRoleId, 'id' => $targetUserId]);
            if ($update->rowCount() !== 1) {
                $this->db->commit();
                return false;
            }

            (new AuditLogModel($this->db))->recordRoleChange(
                $actorUserId,
                $targetUserId,
                (string) $currentRole['libelle'],
                (string) $newRole
            );
            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}
