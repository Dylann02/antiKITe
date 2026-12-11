<?php

declare(strict_types=1);

namespace App\Model;

use PDO;

class OrderStatusHistoryModel
{
    /** @var PDO */
    private $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function record(
        int $orderId,
        ?string $oldStatus,
        string $newStatus,
        int $userId
    ): void {
        $stmt = $this->db->prepare(
            'INSERT INTO historique_statut_commande
                (commande_id, ancien_statut, nouveau_statut, user_id)
             VALUES (:commande_id, :ancien_statut, :nouveau_statut, :user_id)'
        );
        $stmt->execute([
            'commande_id' => $orderId,
            'ancien_statut' => $oldStatus,
            'nouveau_statut' => $newStatus,
            'user_id' => $userId,
        ]);
    }

    /**
     * @return list<array{
     *     id:int,
     *     ancien_statut:?string,
     *     nouveau_statut:string,
     *     user_id:?int,
     *     user_name:?string,
     *     date_changement:string
     * }>
     */
    public function findAllByOrder(int $orderId): array
    {
        $stmt = $this->db->prepare(
            'SELECT historique.id, historique.ancien_statut, historique.nouveau_statut,
                historique.user_id, historique.date_changement,
                users.prenom AS user_first_name, users.nom AS user_last_name
             FROM historique_statut_commande AS historique
             LEFT JOIN users ON users.id = historique.user_id
             WHERE historique.commande_id = :commande_id
             ORDER BY historique.date_changement, historique.id'
        );
        $stmt->execute(['commande_id' => $orderId]);

        $history = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $firstName = $row['user_first_name'];
            $lastName = $row['user_last_name'];
            $history[] = [
                'id' => (int) $row['id'],
                'ancien_statut' => $row['ancien_statut'] !== null
                    ? (string) $row['ancien_statut']
                    : null,
                'nouveau_statut' => (string) $row['nouveau_statut'],
                'user_id' => $row['user_id'] !== null ? (int) $row['user_id'] : null,
                'user_name' => is_string($firstName) && is_string($lastName)
                    ? trim($firstName . ' ' . $lastName)
                    : null,
                'date_changement' => (string) $row['date_changement'],
            ];
        }

        return $history;
    }
}
