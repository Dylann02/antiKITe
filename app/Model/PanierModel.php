<?php

declare(strict_types=1);

namespace App\Model;

use DomainException;
use PDO;
use Throwable;

class PanierModel
{
    private const SHIPPING_COST = 85.0;

    /** @var PDO */
    private $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * @return array{
     *     panierId:?int,
     *     items:list<array{productId:int,name:string,urlimage:?string,epoque:?string,quantity:int,unitPrice:float,subtotal:float}>,
     *     itemCount:int,
     *     subtotal:float,
     *     shippingCost:float,
     *     total:float,
     *     address:?array{nom:string,prenom:string,telephone:?string,rue:string,ville:string,code_postal:string,pays:string}
     * }
     */
    public function pageDataForUser(int $userId): array
    {
        $stmt = $this->db->prepare('SELECT id FROM panier WHERE user_id = :user_id');
        $stmt->execute(['user_id' => $userId]);
        $panierId = $stmt->fetchColumn();
        $panierId = $panierId === false ? null : (int) $panierId;
        $items = [];
        $itemCount = 0;
        $subtotal = 0.0;

        if ($panierId !== null) {
            $itemQuery = $this->db->prepare(
                'SELECT produit.id, produit.nom, produit.urlimage, produit.epoque,
                    detail_panier.quantite, produit.prix
                 FROM detail_panier
                 INNER JOIN produit ON produit.id = detail_panier.produit_id
                 WHERE detail_panier.panier_id = :panier_id AND produit.deleted_at IS NULL
                 ORDER BY detail_panier.id'
            );
            $itemQuery->execute(['panier_id' => $panierId]);
            foreach ($itemQuery->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $quantity = (int) $row['quantite'];
                $unitPrice = (float) $row['prix'];
                $lineSubtotal = $unitPrice * $quantity;
                $items[] = [
                    'productId' => (int) $row['id'],
                    'name' => (string) $row['nom'],
                    'urlimage' => ProduitModel::localImagePath(
                        $row['urlimage'] !== null ? (string) $row['urlimage'] : null
                    ),
                    'epoque' => $row['epoque'] !== null ? (string) $row['epoque'] : null,
                    'quantity' => $quantity,
                    'unitPrice' => $unitPrice,
                    'subtotal' => $lineSubtotal,
                ];
                $itemCount += $quantity;
                $subtotal += $lineSubtotal;
            }
        }

        $addressQuery = $this->db->prepare(
            'SELECT users.nom, users.prenom, users.telephone, adresse.rue, adresse.ville,
                adresse.code_postal, adresse.pays
             FROM adresse
             INNER JOIN users ON users.id = adresse.user_id
             WHERE adresse.user_id = :user_id
             ORDER BY adresse.id
             LIMIT 1'
        );
        $addressQuery->execute(['user_id' => $userId]);
        $addressRow = $addressQuery->fetch(PDO::FETCH_ASSOC);
        $address = false === $addressRow ? null : [
            'nom' => (string) $addressRow['nom'],
            'prenom' => (string) $addressRow['prenom'],
            'telephone' => $addressRow['telephone'] !== null ? (string) $addressRow['telephone'] : null,
            'rue' => (string) $addressRow['rue'],
            'ville' => (string) $addressRow['ville'],
            'code_postal' => (string) $addressRow['code_postal'],
            'pays' => (string) $addressRow['pays'],
        ];
        $shippingCost = $itemCount > 0 ? self::SHIPPING_COST : 0.0;

        return [
            'panierId' => $panierId,
            'items' => $items,
            'itemCount' => $itemCount,
            'subtotal' => $subtotal,
            'shippingCost' => $shippingCost,
            'total' => $subtotal + $shippingCost,
            'address' => $address,
        ];
    }

    public function addProduct(int $userId, int $productId): void
    {
        $this->db->beginTransaction();
        try {
            $product = $this->findAvailableProduct($productId);
            if ((int) $product['stock'] < 1) {
                throw new DomainException('Cet article est actuellement en rupture de stock.');
            }

            $panierId = $this->getOrCreatePanierId($userId);
            $lineQuery = $this->db->prepare(
                'SELECT id, quantite FROM detail_panier WHERE panier_id = :panier_id AND produit_id = :produit_id'
            );
            $lineQuery->execute(['panier_id' => $panierId, 'produit_id' => $productId]);
            $line = $lineQuery->fetch(PDO::FETCH_ASSOC);
            $quantity = is_array($line) ? (int) $line['quantite'] : 0;
            if ($quantity >= (int) $product['stock']) {
                throw new DomainException('La quantité demandée dépasse le stock disponible.');
            }

            if (is_array($line)) {
                $update = $this->db->prepare('UPDATE detail_panier SET quantite = :quantite WHERE id = :id');
                $update->execute(['quantite' => $quantity + 1, 'id' => (int) $line['id']]);
            } else {
                $insert = $this->db->prepare(
                    'INSERT INTO detail_panier (panier_id, produit_id, quantite)
                     VALUES (:panier_id, :produit_id, 1)'
                );
                $insert->execute(['panier_id' => $panierId, 'produit_id' => $productId]);
            }

            $this->touch($panierId);
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function changeProductQuantity(int $userId, int $productId, int $quantity): void
    {
        if ($quantity < 1) {
            throw new DomainException('La quantité doit être supérieure à zéro.');
        }

        $stmt = $this->db->prepare(
            'SELECT panier.id AS panier_id, detail_panier.id AS detail_id,
                produit.stock, produit.actif
             FROM panier
             INNER JOIN detail_panier ON detail_panier.panier_id = panier.id
             INNER JOIN produit ON produit.id = detail_panier.produit_id
             WHERE panier.user_id = :user_id AND produit.id = :produit_id
                AND produit.deleted_at IS NULL'
        );
        $stmt->execute(['user_id' => $userId, 'produit_id' => $productId]);
        $line = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($line) || (int) $line['actif'] !== 1) {
            throw new DomainException('Cet article n’existe pas dans votre panier.');
        }
        if ($quantity > (int) $line['stock']) {
            throw new DomainException('La quantité demandée dépasse le stock disponible.');
        }

        $update = $this->db->prepare('UPDATE detail_panier SET quantite = :quantite WHERE id = :id');
        $update->execute(['quantite' => $quantity, 'id' => (int) $line['detail_id']]);
        $this->touch((int) $line['panier_id']);
    }

    public function removeProduct(int $userId, int $productId): void
    {
        $query = $this->db->prepare('SELECT id FROM panier WHERE user_id = :user_id');
        $query->execute(['user_id' => $userId]);
        $panierId = $query->fetchColumn();
        if ($panierId === false) {
            return;
        }

        $panierId = (int) $panierId;
        (new DetailPanierModel($this->db))->deleteByPanierAndProduit($panierId, $productId);
        $this->touch($panierId);
    }

    private function getOrCreatePanierId(int $userId): int
    {
        $query = $this->db->prepare('SELECT id FROM panier WHERE user_id = :user_id');
        $query->execute(['user_id' => $userId]);
        $panierId = $query->fetchColumn();
        if ($panierId !== false) {
            return (int) $panierId;
        }

        $insert = $this->db->prepare('INSERT INTO panier (user_id) VALUES (:user_id)');
        $insert->execute(['user_id' => $userId]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * @return array<string,mixed>
     */
    private function findAvailableProduct(int $productId): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, stock, actif, deleted_at FROM produit WHERE id = :id'
        );
        $stmt->execute(['id' => $productId]);
        $product = $stmt->fetch(PDO::FETCH_ASSOC);
        if (
            !is_array($product)
            || (int) $product['actif'] !== 1
            || $product['deleted_at'] !== null
        ) {
            throw new DomainException('Cet article n’est plus disponible.');
        }

        return $product;
    }

    private function touch(int $panierId): void
    {
        $stmt = $this->db->prepare('UPDATE panier SET updated_at = :updated_at WHERE id = :id');
        $stmt->execute(['updated_at' => gmdate('Y-m-d H:i:s'), 'id' => $panierId]);
    }
}
