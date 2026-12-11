<?php

declare(strict_types=1);

namespace App\Model;

use PDO;

class AuditLogModel
{
    public const ACTION_FAILED_LOGIN = 'login_failed';
    public const ACTION_PRODUCT_DELETED = 'product_deleted';
    public const ACTION_PRODUCT_ARCHIVED = 'product_archived';
    public const ACTION_ROLE_CHANGED = 'role_changed';

    /** @var PDO */
    private $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * The attempted email is only used to associate an existing account; it is
     * never inserted into the audit log.
     */
    public function recordFailedLogin(string $attemptedEmail): void
    {
        $user = $this->db->prepare('SELECT id FROM users WHERE LOWER(email) = :email LIMIT 1');
        $user->execute(['email' => strtolower(trim($attemptedEmail))]);
        $targetUserId = $user->fetchColumn();

        $stmt = $this->db->prepare(
            'INSERT INTO audit_log (action, target_user_id)
             VALUES (:action, :target_user_id)'
        );
        $stmt->execute([
            'action' => self::ACTION_FAILED_LOGIN,
            'target_user_id' => $targetUserId === false ? null : (int) $targetUserId,
        ]);
    }

    public function recordProductDeletion(
        int $actorUserId,
        int $productId,
        string $productName,
        bool $archived
    ): void {
        $stmt = $this->db->prepare(
            'INSERT INTO audit_log (action, actor_user_id, product_id, product_name)
             VALUES (:action, :actor_user_id, :product_id, :product_name)'
        );
        $stmt->execute([
            'action' => $archived ? self::ACTION_PRODUCT_ARCHIVED : self::ACTION_PRODUCT_DELETED,
            'actor_user_id' => $actorUserId,
            'product_id' => $productId,
            'product_name' => $productName,
        ]);
    }

    public function recordRoleChange(
        int $actorUserId,
        int $targetUserId,
        string $oldRole,
        string $newRole
    ): void {
        $stmt = $this->db->prepare(
            'INSERT INTO audit_log (action, actor_user_id, target_user_id, old_role, new_role)
             VALUES (:action, :actor_user_id, :target_user_id, :old_role, :new_role)'
        );
        $stmt->execute([
            'action' => self::ACTION_ROLE_CHANGED,
            'actor_user_id' => $actorUserId,
            'target_user_id' => $targetUserId,
            'old_role' => $oldRole,
            'new_role' => $newRole,
        ]);
    }

    /**
     * @return array{
     *     entries:list<array<string,mixed>>,
     *     total:int,
     *     page:int,
     *     pageCount:int
     * }
     */
    public function findPage(
        ?string $action,
        ?int $userId,
        ?string $fromDate,
        ?string $toDate,
        int $page,
        int $pageSize
    ): array {
        if ($pageSize < 1 || $pageSize > 100) {
            throw new \InvalidArgumentException('La taille de page doit être comprise entre 1 et 100.');
        }

        $conditions = [];
        $parameters = [];
        if ($action !== null) {
            $conditions[] = 'audit_log.action = :action';
            $parameters['action'] = $action;
        }
        if ($userId !== null) {
            $conditions[] = '(audit_log.actor_user_id = :actor_user_id OR audit_log.target_user_id = :target_user_id)';
            $parameters['actor_user_id'] = $userId;
            $parameters['target_user_id'] = $userId;
        }
        if ($fromDate !== null) {
            $conditions[] = 'DATE(audit_log.created_at) >= :from_date';
            $parameters['from_date'] = $fromDate;
        }
        if ($toDate !== null) {
            $conditions[] = 'DATE(audit_log.created_at) <= :to_date';
            $parameters['to_date'] = $toDate;
        }

        $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);
        $count = $this->db->prepare('SELECT COUNT(*) FROM audit_log' . $where);
        $count->execute($parameters);
        $total = (int) $count->fetchColumn();
        $pageCount = max(1, (int) ceil($total / $pageSize));
        $page = max(1, min($page, $pageCount));
        $offset = ($page - 1) * $pageSize;

        $stmt = $this->db->prepare(
            'SELECT audit_log.id, audit_log.action, audit_log.actor_user_id,
                audit_log.target_user_id, audit_log.product_id, audit_log.product_name,
                audit_log.old_role, audit_log.new_role, audit_log.created_at,
                actor.prenom AS actor_first_name, actor.nom AS actor_last_name,
                target.prenom AS target_first_name, target.nom AS target_last_name
             FROM audit_log
             LEFT JOIN users AS actor ON actor.id = audit_log.actor_user_id
             LEFT JOIN users AS target ON target.id = audit_log.target_user_id'
            . $where . '
             ORDER BY audit_log.created_at DESC, audit_log.id DESC
             LIMIT ' . $pageSize . ' OFFSET ' . $offset
        );
        $stmt->execute($parameters);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $entries = [];
        foreach ($rows as $row) {
            $row['actor_name'] = $this->fullName($row['actor_first_name'], $row['actor_last_name']);
            $row['target_name'] = $this->fullName($row['target_first_name'], $row['target_last_name']);
            unset(
                $row['actor_first_name'],
                $row['actor_last_name'],
                $row['target_first_name'],
                $row['target_last_name']
            );
            $entries[] = $row;
        }

        return [
            'entries' => $entries,
            'total' => $total,
            'page' => $page,
            'pageCount' => $pageCount,
        ];
    }

    /**
     * @param mixed $firstName
     * @param mixed $lastName
     */
    private function fullName($firstName, $lastName): ?string
    {
        if (!is_string($firstName) || !is_string($lastName)) {
            return null;
        }

        return trim($firstName . ' ' . $lastName);
    }
}
