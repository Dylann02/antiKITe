<?php

declare(strict_types=1);

namespace App\Model;

use PDO;

class DetailPanierModel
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
    public function findAllByPanier(int $panierId): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM detail_panier WHERE panier_id = :panier_id ORDER BY id'
        );
        $stmt->execute(['panier_id' => $panierId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function deleteByPanierAndProduit(int $panierId, int $produitId): void
    {
        $stmt = $this->db->prepare(
            'DELETE FROM detail_panier WHERE panier_id = :panier_id AND produit_id = :produit_id'
        );
        $stmt->execute(['panier_id' => $panierId, 'produit_id' => $produitId]);
    }
}
