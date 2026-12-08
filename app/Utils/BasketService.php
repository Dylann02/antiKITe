<?php

declare(strict_types=1);

namespace App\Utils;

use flight\database\SimplePdo;
use DomainException;
use Throwable;

final class BasketService
{
    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /**
     * @return array{
     *     basketId: ?int,
     *     items: list<array{productId: int, name: string, urlimage: ?string, epoque: ?string, quantity: int, unitPrice: float, subtotal: float}>,
     *     itemCount: int,
     *     subtotal: float,
     *     address: ?array{nom: string, prenom: string, telephone: ?string, rue: string, ville: string, code_postal: string, pays: string}
     * }
     */
    public function getForUser(int $userId): array
    {
        $basket = $this->db->fetchRow(
            'SELECT id FROM panier WHERE user_id = ?',
            [$userId]
        );
        $basketId = $basket === null ? null : (int) $basket->getData()['id'];
        $items = [];
        $itemCount = 0;
        $subtotal = 0.0;

        if ($basketId !== null) {
            foreach ($this->db->fetchAll(
                'SELECT produit.id AS product_id, produit.nom, produit.urlimage, produit.epoque,
                        produit.prix, detail_panier.quantite
                 FROM detail_panier
                 INNER JOIN produit ON produit.id = detail_panier.produit_id
                 WHERE detail_panier.panier_id = ?
                 ORDER BY detail_panier.id',
                [$basketId]
            ) as $row) {
                $data = is_array($row) ? $row : $row->getData();
                $quantity = (int) $data['quantite'];
                $unitPrice = (float) $data['prix'];
                $lineSubtotal = $unitPrice * $quantity;

                $items[] = [
                    'productId' => (int) $data['product_id'],
                    'name' => (string) $data['nom'],
                    'urlimage' => $this->localImagePath(
                        isset($data['urlimage']) ? (string) $data['urlimage'] : null
                    ),
                    'epoque' => isset($data['epoque']) ? (string) $data['epoque'] : null,
                    'quantity' => $quantity,
                    'unitPrice' => $unitPrice,
                    'subtotal' => $lineSubtotal,
                ];
                $itemCount += $quantity;
                $subtotal += $lineSubtotal;
            }
        }

        $addressRow = $this->db->fetchRow(
            'SELECT users.nom, users.prenom, users.telephone,
                    adresse.rue, adresse.ville, adresse.code_postal, adresse.pays
             FROM adresse
             INNER JOIN users ON users.id = adresse.user_id
             WHERE adresse.user_id = ?
             ORDER BY adresse.id ASC',
            [$userId]
        );
        $address = null;
        if ($addressRow !== null) {
            $data = $addressRow->getData();
            $address = [
                'nom' => (string) $data['nom'],
                'prenom' => (string) $data['prenom'],
                'telephone' => isset($data['telephone']) ? (string) $data['telephone'] : null,
                'rue' => (string) $data['rue'],
                'ville' => (string) $data['ville'],
                'code_postal' => (string) $data['code_postal'],
                'pays' => (string) $data['pays'],
            ];
        }

        return [
            'basketId' => $basketId,
            'items' => $items,
            'itemCount' => $itemCount,
            'subtotal' => $subtotal,
            'address' => $address,
        ];
    }

    public function addItem(int $userId, int $productId): void
    {
        $this->db->beginTransaction();

        try {
            $product = $this->db->fetchRow(
                'SELECT stock FROM produit WHERE id = ? AND actif = 1',
                [$productId]
            );
            if ($product === null) {
                throw new DomainException('Cet article n’est plus disponible.');
            }

            $stock = (int) $product->getData()['stock'];
            if ($stock < 1) {
                throw new DomainException('Cet article est actuellement en rupture de stock.');
            }

            $basket = $this->db->fetchRow(
                'SELECT id FROM panier WHERE user_id = ?',
                [$userId]
            );
            if ($basket === null) {
                $this->db->runQuery('INSERT INTO panier (user_id) VALUES (?)', [$userId]);
                $basketId = (int) $this->db->lastInsertId();
            } else {
                $basketId = (int) $basket->getData()['id'];
            }

            $line = $this->db->fetchRow(
                'SELECT quantite FROM detail_panier WHERE panier_id = ? AND produit_id = ?',
                [$basketId, $productId]
            );
            $quantity = $line === null ? 0 : (int) $line->getData()['quantite'];
            if ($quantity >= $stock) {
                throw new DomainException('La quantité demandée dépasse le stock disponible.');
            }

            if ($line === null) {
                $this->db->runQuery(
                    'INSERT INTO detail_panier (panier_id, produit_id, quantite) VALUES (?, ?, 1)',
                    [$basketId, $productId]
                );
            } else {
                $this->db->runQuery(
                    'UPDATE detail_panier SET quantite = ? WHERE panier_id = ? AND produit_id = ?',
                    [$quantity + 1, $basketId, $productId]
                );
            }

            $this->touchBasket($basketId);
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function setQuantity(int $userId, int $productId, int $quantity): void
    {
        if ($quantity < 1) {
            throw new DomainException('La quantité doit être supérieure à zéro.');
        }

        $this->db->beginTransaction();

        try {
            $line = $this->db->fetchRow(
                'SELECT detail_panier.panier_id, produit.stock
                 FROM detail_panier
                 INNER JOIN panier ON panier.id = detail_panier.panier_id
                 INNER JOIN produit ON produit.id = detail_panier.produit_id
                 WHERE panier.user_id = ? AND detail_panier.produit_id = ? AND produit.actif = 1',
                [$userId, $productId]
            );
            if ($line === null) {
                throw new DomainException('Cet article n’existe pas dans votre panier.');
            }

            $data = $line->getData();
            if ($quantity > (int) $data['stock']) {
                throw new DomainException('La quantité demandée dépasse le stock disponible.');
            }

            $basketId = (int) $data['panier_id'];
            $this->db->runQuery(
                'UPDATE detail_panier SET quantite = ? WHERE panier_id = ? AND produit_id = ?',
                [$quantity, $basketId, $productId]
            );
            $this->touchBasket($basketId);
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function removeItem(int $userId, int $productId): void
    {
        $basket = $this->db->fetchRow(
            'SELECT id FROM panier WHERE user_id = ?',
            [$userId]
        );
        if ($basket === null) {
            return;
        }

        $basketId = (int) $basket->getData()['id'];
        $this->db->runQuery(
            'DELETE FROM detail_panier WHERE panier_id = ? AND produit_id = ?',
            [$basketId, $productId]
        );
        $this->touchBasket($basketId);
    }

    private function touchBasket(int $basketId): void
    {
        $this->db->runQuery(
            'UPDATE panier SET updated_at = CURRENT_TIMESTAMP WHERE id = ?',
            [$basketId]
        );
    }

    private function localImagePath(?string $path): ?string
    {
        if ($path === null || !preg_match(
            '~\Aassets/images/[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*\.(?:avif|gif|jpe?g|png|webp)\z~iD',
            $path
        )) {
            return null;
        }

        return $path;
    }
}
