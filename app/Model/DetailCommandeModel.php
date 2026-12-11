<?php

declare(strict_types=1);

namespace App\Model;

use PDO;

class DetailCommandeModel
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
    public function findAllByCommande(int $commandeId): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM detail_commande WHERE commande_id = :commande_id ORDER BY id'
        );
        $stmt->execute(['commande_id' => $commandeId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function create(int $commandeId, int $produitId, int $quantity, float $unitPrice): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO detail_commande (commande_id, produit_id, quantite, prix_unitaire)
             VALUES (:commande_id, :produit_id, :quantite, :prix_unitaire)'
        );
        $stmt->execute([
            'commande_id' => $commandeId,
            'produit_id' => $produitId,
            'quantite' => $quantity,
            'prix_unitaire' => $unitPrice,
        ]);
    }
}
