<?php

declare(strict_types=1);

namespace App\Model;

use PDO;
use RuntimeException;

class PostModel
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
        $stmt = $this->db->query(
            'SELECT id, title, content, created_at FROM posts ORDER BY id DESC'
        );
        if ($stmt === false) {
            throw new RuntimeException('Impossible de charger les articles.');
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<string,mixed>|false
     */
    public function findById(int $id)
    {
        $stmt = $this->db->prepare('SELECT id, title, content, created_at FROM posts WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
}
