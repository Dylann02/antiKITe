<?php

declare(strict_types=1);

namespace App\Model;

use DomainException;
use PDO;
use RuntimeException;
use Throwable;

class CommandeModel
{
    public const STATUS_PENDING = 'En attente';
    public const STATUS_VALIDATED = 'Validée';
    public const STATUS_SHIPPED = 'Expédiée';

    private const SHIPPING_COST = 85.0;
    private const ALLOWED_TRANSITIONS = [
        self::STATUS_PENDING => [self::STATUS_VALIDATED],
        self::STATUS_VALIDATED => [self::STATUS_SHIPPED],
        self::STATUS_SHIPPED => [],
    ];

    /** @var PDO */
    private $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * @return list<array{id:int,date_commande:string,statut:string,total:float}>
     */
    public function lister(): array
    {
        $stmt = $this->db->query(
            'SELECT id, date_commande, statut, total FROM commande ORDER BY id DESC'
        );
        if ($stmt === false) {
            throw new RuntimeException('Impossible de charger les commandes.');
        }

        $orders = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $orders[] = $this->formatApiOrder($row);
        }

        return $orders;
    }

    /**
     * @return array{id:int,date_commande:string,statut:string,total:float}|null
     */
    public function findByIdForApi(int $orderId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, date_commande, statut, total FROM commande WHERE id = :id'
        );
        $stmt->execute(['id' => $orderId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        return $this->formatApiOrder($row);
    }

    /**
     * @param array<string,mixed> $row
     * @return array{id:int,date_commande:string,statut:string,total:float}
     */
    private function formatApiOrder(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'date_commande' => (string) $row['date_commande'],
            'statut' => (string) $row['statut'],
            'total' => (float) $row['total'],
        ];
    }

    /**
     * @return array{
     *     pendingCount:int,
     *     validatedCount:int,
     *     shippedCount:int,
     *     recentOrders:list<array{id:int,reference:string,customer:string,city:string,date:string,total:float,status:string,canValidate:bool,canShip:bool}>
     * }
     */
    public function managerOverview(): array
    {
        $countQuery = $this->db->query(
            'SELECT statut, COUNT(*) AS quantity FROM commande GROUP BY statut'
        );
        if ($countQuery === false) {
            throw new RuntimeException('Impossible de charger les statistiques de commandes.');
        }
        $counts = [
            self::STATUS_PENDING => 0,
            self::STATUS_VALIDATED => 0,
            self::STATUS_SHIPPED => 0,
        ];
        foreach ($countQuery->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (isset($counts[$row['statut']])) {
                $counts[$row['statut']] = (int) $row['quantity'];
            }
        }

        $query = $this->db->query(
            'SELECT commande.id, commande.date_commande, commande.statut, commande.total,
                client.prenom AS client_first_name, client.nom AS client_last_name, adresse.ville
             FROM commande
             LEFT JOIN users AS client ON client.id = commande.user_id
             LEFT JOIN adresse ON adresse.id = commande.adresse_id
             ORDER BY commande.id DESC
             LIMIT 5'
        );
        if ($query === false) {
            throw new RuntimeException('Impossible de charger les dernières commandes.');
        }
        $recentOrders = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $dateValue = (string) ($row['date_commande'] ?? '');
            $timestamp = strtotime($dateValue);
            $status = (string) $row['statut'];
            $id = (int) $row['id'];
            $recentOrders[] = [
                'id' => $id,
                'reference' => '#CMD-' . str_pad((string) $id, 3, '0', STR_PAD_LEFT),
                'customer' => trim(
                    (string) ($row['client_first_name'] ?? '') . ' ' . (string) ($row['client_last_name'] ?? '')
                ),
                'city' => (string) ($row['ville'] ?? ''),
                'date' => $timestamp === false ? $dateValue : date('d/m/Y', $timestamp),
                'total' => (float) $row['total'],
                'status' => $status,
                'canValidate' => $status === self::STATUS_PENDING,
                'canShip' => $status === self::STATUS_VALIDATED,
            ];
        }

        return [
            'pendingCount' => $counts[self::STATUS_PENDING],
            'validatedCount' => $counts[self::STATUS_VALIDATED],
            'shippedCount' => $counts[self::STATUS_SHIPPED],
            'recentOrders' => $recentOrders,
        ];
    }

    public function placeFromPanier(int $userId): int
    {
        $this->db->beginTransaction();
        try {
            $panierQuery = $this->db->prepare('SELECT id FROM panier WHERE user_id = :user_id');
            $panierQuery->execute(['user_id' => $userId]);
            $panierId = $panierQuery->fetchColumn();
            if ($panierId === false) {
                throw new DomainException('Votre panier est vide.');
            }

            $addressQuery = $this->db->prepare(
                'SELECT id FROM adresse WHERE user_id = :user_id ORDER BY id LIMIT 1'
            );
            $addressQuery->execute(['user_id' => $userId]);
            $addressId = $addressQuery->fetchColumn();
            if ($addressId === false) {
                throw new DomainException('Ajoutez une adresse de livraison avant de commander.');
            }

            $itemsQuery = $this->db->prepare(
                'SELECT detail_panier.id AS detail_id, detail_panier.produit_id,
                    detail_panier.quantite, produit.prix, produit.stock, produit.actif,
                    produit.deleted_at
                 FROM detail_panier
                 INNER JOIN produit ON produit.id = detail_panier.produit_id
                 WHERE detail_panier.panier_id = :panier_id
                 ORDER BY detail_panier.id'
            );
            $itemsQuery->execute(['panier_id' => (int) $panierId]);
            $items = $itemsQuery->fetchAll(PDO::FETCH_ASSOC);
            if ($items === []) {
                throw new DomainException('Votre panier est vide.');
            }

            $total = self::SHIPPING_COST;
            foreach ($items as $item) {
                if (
                    (int) $item['actif'] !== 1
                    || $item['deleted_at'] !== null
                    || (int) $item['quantite'] < 1
                    || (int) $item['quantite'] > (int) $item['stock']
                ) {
                    throw new DomainException(
                        'Un article du panier n’est plus disponible dans la quantité demandée.'
                    );
                }
                $total += (float) $item['prix'] * (int) $item['quantite'];
            }

            $insertOrder = $this->db->prepare(
                'INSERT INTO commande (user_id, adresse_id, total, statut)
                 VALUES (:user_id, :adresse_id, :total, :statut)'
            );
            $insertOrder->execute([
                'user_id' => $userId,
                'adresse_id' => (int) $addressId,
                'total' => $total,
                'statut' => self::STATUS_PENDING,
            ]);
            $commandeId = (int) $this->db->lastInsertId();
            (new OrderStatusHistoryModel($this->db))->record(
                $commandeId,
                null,
                self::STATUS_PENDING,
                $userId
            );

            $insertDetail = new DetailCommandeModel($this->db);
            $updateStock = $this->db->prepare('UPDATE produit SET stock = stock - :quantity WHERE id = :id');
            $deletePanierItem = $this->db->prepare('DELETE FROM detail_panier WHERE id = :id');
            foreach ($items as $item) {
                $quantity = (int) $item['quantite'];
                $insertDetail->create($commandeId, (int) $item['produit_id'], $quantity, (float) $item['prix']);
                $updateStock->execute(['quantity' => $quantity, 'id' => (int) $item['produit_id']]);
                $deletePanierItem->execute(['id' => (int) $item['detail_id']]);
            }

            $this->db->commit();
            return $commandeId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array{id:int,reference:string,status:string,total:float,date:string,customer:string,city:string,manager:string}|null
     */
    public function findByIdForAdmin(int $orderId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT commande.id, commande.statut, commande.total, commande.date_commande,
                client.prenom AS client_first_name, client.nom AS client_last_name,
                manager.prenom AS manager_first_name, manager.nom AS manager_last_name,
                adresse.ville
             FROM commande
             LEFT JOIN users AS client ON client.id = commande.user_id
             LEFT JOIN users AS manager ON manager.id = commande.gestionnaire_id
             LEFT JOIN adresse ON adresse.id = commande.adresse_id
             WHERE commande.id = :id'
        );
        $stmt->execute(['id' => $orderId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        $id = (int) $row['id'];
        return [
            'id' => $id,
            'reference' => '#CMD-' . str_pad((string) $id, 3, '0', STR_PAD_LEFT),
            'status' => (string) $row['statut'],
            'total' => (float) $row['total'],
            'date' => (string) $row['date_commande'],
            'customer' => trim(
                (string) ($row['client_first_name'] ?? '') . ' ' . (string) ($row['client_last_name'] ?? '')
            ),
            'city' => (string) ($row['ville'] ?? ''),
            'manager' => trim(
                (string) ($row['manager_first_name'] ?? '') . ' ' . (string) ($row['manager_last_name'] ?? '')
            ),
        ];
    }

    public function validateForManager(int $orderId, int $managerId): bool
    {
        return $this->transitionStatus(
            $orderId,
            self::STATUS_PENDING,
            self::STATUS_VALIDATED,
            $managerId,
            'Cette commande ne peut plus être validée.'
        );
    }

    public function shipForManager(int $orderId, int $managerId): bool
    {
        return $this->transitionStatus(
            $orderId,
            self::STATUS_VALIDATED,
            self::STATUS_SHIPPED,
            $managerId,
            'Seules les commandes validées peuvent être expédiées.'
        );
    }

    private function transitionStatus(
        int $orderId,
        string $expectedStatus,
        string $newStatus,
        int $actorUserId,
        string $invalidTransitionMessage
    ): bool {
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare('SELECT statut FROM commande WHERE id = :id');
            $query->execute(['id' => $orderId]);
            $status = $query->fetchColumn();
            if ($status === false) {
                $this->db->commit();
                return false;
            }

            $oldStatus = (string) $status;
            if (
                $oldStatus !== $expectedStatus
                || !in_array($newStatus, self::ALLOWED_TRANSITIONS[$oldStatus] ?? [], true)
            ) {
                throw new DomainException($invalidTransitionMessage);
            }

            if ($newStatus === self::STATUS_VALIDATED) {
                $update = $this->db->prepare(
                    'UPDATE commande
                     SET statut = :statut, gestionnaire_id = :gestionnaire_id, date_validation = :date_validation
                     WHERE id = :id AND statut = :ancien_statut'
                );
                $update->execute([
                    'statut' => $newStatus,
                    'gestionnaire_id' => $actorUserId,
                    'date_validation' => date('Y-m-d H:i:s'),
                    'id' => $orderId,
                    'ancien_statut' => $oldStatus,
                ]);
            } else {
                $update = $this->db->prepare(
                    'UPDATE commande
                     SET statut = :statut WHERE id = :id AND statut = :ancien_statut'
                );
                $update->execute([
                    'statut' => $newStatus,
                    'id' => $orderId,
                    'ancien_statut' => $oldStatus,
                ]);
            }
            if ($update->rowCount() !== 1) {
                throw new DomainException($invalidTransitionMessage);
            }

            (new OrderStatusHistoryModel($this->db))->record(
                $orderId,
                $oldStatus,
                $newStatus,
                $actorUserId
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
