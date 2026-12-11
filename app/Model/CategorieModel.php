<?php

declare(strict_types=1);

namespace App\Model;

use PDO;
use RuntimeException;

class CategorieModel
{
    /** @var PDO */
    private $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * @return list<array{id:int,libelle:string}>
     */
    public function allForSelect(): array
    {
        $stmt = $this->db->query('SELECT id, libelle FROM categorie ORDER BY libelle');
        if ($stmt === false) {
            throw new RuntimeException('Impossible de charger les catégories.');
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map(static function (array $row): array {
            return ['id' => (int) $row['id'], 'libelle' => (string) $row['libelle']];
        }, $rows);
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function findAll(): array
    {
        $stmt = $this->db->query('SELECT * FROM categorie ORDER BY id');
        if ($stmt === false) {
            throw new RuntimeException('Impossible de charger les catégories.');
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<string,mixed>|false
     */
    public function findById(int $id)
    {
        $stmt = $this->db->prepare('SELECT * FROM categorie WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
}
