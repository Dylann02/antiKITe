<?php

declare(strict_types=1);

namespace App\Model;

use DomainException;
use flight\ActiveRecord;
use flight\database\SimplePdo;
use Throwable;

/**
 * @property int         $id
 * @property int         $user_id
 * @property string|null $updated_at
 * @property User        $user
 * @property BasketItem[] $items
 */
class Basket extends ActiveRecord
{
    /** @var SimplePdo */
    private $db;

    /** @var array<string,array<mixed>> */
    protected array $relations = [
        'user' => [self::BELONGS_TO, User::class, 'user_id'],
        'items' => [self::HAS_MANY, BasketItem::class, 'panier_id'],
    ];

    public function __construct(SimplePdo $databaseConnection)
    {
        $this->db = $databaseConnection;
        parent::__construct($databaseConnection, 'panier');
    }

    /**
     * @return array{
     *     basketId:?int,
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
        $basket = (new self($this->db))->eq('user_id', $userId)->find();
        $basketId = $basket instanceof self && $basket->isHydrated() ? (int) $basket->id : null;
        $items = [];
        $itemCount = 0;
        $subtotal = 0.0;

        if ($basketId !== null) {
            $itemQuery = new BasketItem($this->db);
            $basketItems = $itemQuery
                ->with('product')
                ->eq('panier_id', $basketId)
                ->orderByColumn('id')
                ->findAll();

            foreach ($basketItems as $basketItem) {
                if (!$basketItem instanceof BasketItem) {
                    continue;
                }

                $product = $basketItem->product;
                if (!$product instanceof Product || !$product->isHydrated()) {
                    continue;
                }

                $lineData = $basketItem->getData();
                $productData = $product->getData();
                $quantity = (int) $lineData['quantite'];
                $unitPrice = (float) $productData['prix'];
                $lineSubtotal = $unitPrice * $quantity;

                $items[] = [
                    'productId' => (int) $productData['id'],
                    'name' => (string) $productData['nom'],
                    'urlimage' => Product::localImagePath(
                        isset($productData['urlimage']) ? (string) $productData['urlimage'] : null
                    ),
                    'epoque' => isset($productData['epoque']) ? (string) $productData['epoque'] : null,
                    'quantity' => $quantity,
                    'unitPrice' => $unitPrice,
                    'subtotal' => $lineSubtotal,
                ];
                $itemCount += $quantity;
                $subtotal += $lineSubtotal;
            }
        }

        $addressQuery = new Address($this->db);
        $addressRecord = $addressQuery
            ->with('user')
            ->eq('user_id', $userId)
            ->orderByColumn('id')
            ->find();
        $address = null;
        if ($addressRecord instanceof Address && $addressRecord->isHydrated()) {
            $user = $addressRecord->user;
            if ($user instanceof User && $user->isHydrated()) {
                $addressData = $addressRecord->getData();
                $userData = $user->getData();
                $address = [
                    'nom' => (string) $userData['nom'],
                    'prenom' => (string) $userData['prenom'],
                    'telephone' => isset($userData['telephone']) ? (string) $userData['telephone'] : null,
                    'rue' => (string) $addressData['rue'],
                    'ville' => (string) $addressData['ville'],
                    'code_postal' => (string) $addressData['code_postal'],
                    'pays' => (string) $addressData['pays'],
                ];
            }
        }

        $shippingCost = $itemCount > 0 ? 85.0 : 0.0;

        return [
            'basketId' => $basketId,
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
            $product = (new Product($this->db))->find($productId);
            if (!($product instanceof Product) || !$product->isHydrated() || (int) $product->actif !== 1) {
                throw new DomainException('Cet article n’est plus disponible.');
            }
            if ((int) $product->stock < 1) {
                throw new DomainException('Cet article est actuellement en rupture de stock.');
            }

            $basket = (new self($this->db))->eq('user_id', $userId)->find();
            if (!($basket instanceof self) || !$basket->isHydrated()) {
                $basket = new self($this->db);
                $basket->user_id = $userId;
                $basket->insert();
            }
            $basketId = (int) $basket->id;

            $line = (new BasketItem($this->db))
                ->eq('panier_id', $basketId)
                ->eq('produit_id', $productId)
                ->find();
            if (!($line instanceof BasketItem)) {
                throw new DomainException('Impossible de mettre à jour le panier.');
            }
            $quantity = $line->isHydrated() ? (int) $line->quantite : 0;
            if ($quantity >= (int) $product->stock) {
                throw new DomainException('La quantité demandée dépasse le stock disponible.');
            }

            if ($line->isHydrated()) {
                $line->quantite = $quantity + 1;
                $line->update();
            } else {
                $line->panier_id = $basketId;
                $line->produit_id = $productId;
                $line->quantite = 1;
                $line->insert();
            }

            $this->touch($basketId);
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

        $this->db->beginTransaction();
        try {
            $basket = (new self($this->db))->eq('user_id', $userId)->find();
            if (!($basket instanceof self) || !$basket->isHydrated()) {
                throw new DomainException('Cet article n’existe pas dans votre panier.');
            }

            $basketId = (int) $basket->id;
            $line = (new BasketItem($this->db))
                ->eq('panier_id', $basketId)
                ->eq('produit_id', $productId)
                ->find();
            $product = (new Product($this->db))->find($productId);
            if (
                !($line instanceof BasketItem)
                || !($product instanceof Product)
                || !$line->isHydrated()
                || !$product->isHydrated()
                || (int) $product->actif !== 1
            ) {
                throw new DomainException('Cet article n’existe pas dans votre panier.');
            }
            if ($quantity > (int) $product->stock) {
                throw new DomainException('La quantité demandée dépasse le stock disponible.');
            }

            $line->quantite = $quantity;
            $line->update();
            $this->touch($basketId);
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function removeProduct(int $userId, int $productId): void
    {
        $basket = (new self($this->db))->eq('user_id', $userId)->find();
        if (!($basket instanceof self) || !$basket->isHydrated()) {
            return;
        }

        $basketId = (int) $basket->id;
        $line = (new BasketItem($this->db))
            ->eq('panier_id', $basketId)
            ->eq('produit_id', $productId)
            ->find();
        if (!($line instanceof BasketItem)) {
            return;
        }
        if ($line->isHydrated()) {
            $line->delete();
        }
        $this->touch($basketId);
    }

    private function touch(int $basketId): void
    {
        $basket = (new self($this->db))->find($basketId);
        if ($basket instanceof self && $basket->isHydrated()) {
            $basket->updated_at = gmdate('Y-m-d H:i:s');
            $basket->update();
        }
    }
}
