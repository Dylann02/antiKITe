<?php

declare(strict_types=1);

namespace App\Model;

use PDO;
use RuntimeException;

class RoleModel
{
    /** @var PDO */
    private $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function findAll(): array
    {
        $stmt = $this->db->query('SELECT id, libelle FROM role ORDER BY id');
        if ($stmt === false) {
            throw new RuntimeException('Impossible de charger les rôles.');
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<string,mixed>|false
     */
    public function findById(int $id)
    {
        $stmt = $this->db->prepare('SELECT id, libelle FROM role WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
}
