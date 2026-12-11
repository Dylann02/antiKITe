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

    /** @var PDO */
    private $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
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

    public function validateForManager(int $orderId, int $managerId): bool
    {
        $query = $this->db->prepare('SELECT statut FROM commande WHERE id = :id');
        $query->execute(['id' => $orderId]);
        $status = $query->fetchColumn();
        if ($status === false) {
            return false;
        }
        if ($status !== self::STATUS_PENDING) {
            throw new DomainException('Cette commande ne peut plus être validée.');
        }

        $update = $this->db->prepare(
            'UPDATE commande
             SET statut = :statut, gestionnaire_id = :gestionnaire_id, date_validation = :date_validation
             WHERE id = :id AND statut = :pending'
        );
        $update->execute([
            'statut' => self::STATUS_VALIDATED,
            'gestionnaire_id' => $managerId,
            'date_validation' => date('Y-m-d H:i:s'),
            'id' => $orderId,
            'pending' => self::STATUS_PENDING,
        ]);
        if ($update->rowCount() === 0) {
            throw new DomainException('Cette commande ne peut plus être validée.');
        }

        return true;
    }

    public function shipForManager(int $orderId): bool
    {
        $query = $this->db->prepare('SELECT statut FROM commande WHERE id = :id');
        $query->execute(['id' => $orderId]);
        $status = $query->fetchColumn();
        if ($status === false) {
            return false;
        }
        if ($status !== self::STATUS_VALIDATED) {
            throw new DomainException('Seules les commandes validées peuvent être expédiées.');
        }

        $update = $this->db->prepare(
            'UPDATE commande SET statut = :statut WHERE id = :id AND statut = :validated'
        );
        $update->execute([
            'statut' => self::STATUS_SHIPPED,
            'id' => $orderId,
            'validated' => self::STATUS_VALIDATED,
        ]);
        if ($update->rowCount() === 0) {
            throw new DomainException('Seules les commandes validées peuvent être expédiées.');
        }

        return true;
    }
}
