<?php

declare(strict_types=1);

namespace App\Model;

use DomainException;
use flight\ActiveRecord;
use flight\database\SimplePdo;

/**
 * @property int         $id
 * @property int         $user_id
 * @property int         $adresse_id
 * @property float       $total
 * @property string      $statut
 * @property string|null $date_commande
 * @property int|null    $gestionnaire_id
 * @property string|null $date_validation
 * @property User        $customer
 * @property Address     $address
 * @property User|null   $manager
 * @property OrderItem[] $items
 */
class Order extends ActiveRecord
{
    public const STATUS_PENDING = 'En attente';
    public const STATUS_VALIDATED = 'Validée';
    public const STATUS_SHIPPED = 'Expédiée';

    /** @var mixed */
    private $db;

    /** @var array<string,array<mixed>> */
    protected array $relations = [
        'customer' => [self::BELONGS_TO, User::class, 'user_id'],
        'address' => [self::BELONGS_TO, Address::class, 'adresse_id'],
        'manager' => [self::BELONGS_TO, User::class, 'gestionnaire_id'],
        'items' => [self::HAS_MANY, OrderItem::class, 'commande_id'],
    ];

    /**
     */
    public function __construct($databaseConnection)
    {
        $this->db = $databaseConnection;
        parent::__construct($databaseConnection, 'commande');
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
        $recentOrders = [];
        $orders = (new self($this->db))
            ->with(['customer', 'address'])
            ->orderByColumn('id', 'DESC')
            ->limit(5)
            ->findAll();

        foreach ($orders as $order) {
            if (!$order instanceof self) {
                continue;
            }

            $customer = $order->customer;
            $address = $order->address;
            $orderData = $order->getData();
            $customerData = $customer instanceof User ? $customer->getData() : [];
            $addressData = $address instanceof Address ? $address->getData() : [];
            $dateValue = (string) ($orderData['date_commande'] ?? '');
            $timestamp = strtotime($dateValue);

            $recentOrders[] = [
                'id' => (int) $orderData['id'],
                'reference' => '#CMD-' . str_pad((string) $orderData['id'], 3, '0', STR_PAD_LEFT),
                'customer' => trim(
                    (string) ($customerData['prenom'] ?? '') . ' ' . (string) ($customerData['nom'] ?? '')
                ),
                'city' => (string) ($addressData['ville'] ?? ''),
                'date' => $timestamp === false ? $dateValue : date('d/m/Y', $timestamp),
                'total' => (float) $orderData['total'],
                'status' => (string) $orderData['statut'],
                'canValidate' => (string) $orderData['statut'] === self::STATUS_PENDING,
                'canShip' => (string) $orderData['statut'] === self::STATUS_VALIDATED,
            ];
        }

        return [
            'pendingCount' => $this->countForStatus(self::STATUS_PENDING),
            'validatedCount' => $this->countForStatus(self::STATUS_VALIDATED),
            'shippedCount' => $this->countForStatus(self::STATUS_SHIPPED),
            'recentOrders' => $recentOrders,
        ];
    }

    public function placeFromBasket(int $userId): int
    {
        $connection = $this->simplePdo();
        $connection->beginTransaction();

        try {
            $basket = (new Basket($connection))->eq('user_id', $userId)->find();
            if (!($basket instanceof Basket) || !$basket->isHydrated()) {
                throw new DomainException('Votre panier est vide.');
            }

            $address = (new Address($connection))->eq('user_id', $userId)->orderByColumn('id')->find();
            if (!($address instanceof Address) || !$address->isHydrated()) {
                throw new DomainException('Ajoutez une adresse de livraison avant de commander.');
            }

            $basketItems = (new BasketItem($connection))
                ->eq('panier_id', (int) $basket->id)
                ->orderByColumn('id')
                ->findAll();
            if ($basketItems === []) {
                throw new DomainException('Votre panier est vide.');
            }

            $items = [];
            $total = 85.0;
            foreach ($basketItems as $basketItem) {
                if (!$basketItem instanceof BasketItem || !$basketItem->isHydrated()) {
                    continue;
                }

                $quantity = (int) $basketItem->quantite;
                $product = (new Product($connection))->find((int) $basketItem->produit_id);
                if (
                    !($product instanceof Product)
                    || !$product->isHydrated()
                    || (int) $product->actif !== 1
                    || $quantity < 1
                    || $quantity > (int) $product->stock
                ) {
                    throw new DomainException('Un article du panier n’est plus disponible dans la quantité demandée.');
                }

                $unitPrice = (float) $product->prix;
                $total += $unitPrice * $quantity;
                $items[] = [
                    'basketItem' => $basketItem,
                    'product' => $product,
                    'quantity' => $quantity,
                    'unitPrice' => $unitPrice,
                ];
            }

            if ($items === []) {
                throw new DomainException('Votre panier est vide.');
            }

            $order = new self($connection);
            $order->user_id = $userId;
            $order->adresse_id = (int) $address->id;
            $order->total = $total;
            $order->statut = self::STATUS_PENDING;
            $order->insert();
            $orderId = (int) $order->id;

            foreach ($items as $item) {
                $orderItem = new OrderItem($connection);
                $orderItem->commande_id = $orderId;
                $orderItem->produit_id = (int) $item['product']->id;
                $orderItem->quantite = $item['quantity'];
                $orderItem->prix_unitaire = $item['unitPrice'];
                $orderItem->insert();

                $item['product']->stock = (int) $item['product']->stock - $item['quantity'];
                $item['product']->update();
                $item['basketItem']->delete();
            }

            $connection->commit();
            return $orderId;
        } catch (\Throwable $e) {
            $connection->rollback();
            throw $e;
        }
    }

    public function validateForManager(int $orderId, int $managerId): bool
    {
        $order = (new self($this->db))->find($orderId);
        if (!($order instanceof self) || !$order->isHydrated()) {
            return false;
        }
        if ((string) $order->statut !== self::STATUS_PENDING) {
            throw new DomainException('Cette commande ne peut plus être validée.');
        }

        $order->statut = self::STATUS_VALIDATED;
        $order->gestionnaire_id = $managerId;
        $order->date_validation = date('Y-m-d H:i:s');
        $order->update();

        return true;
    }

    public function shipForManager(int $orderId): bool
    {
        $order = (new self($this->db))->find($orderId);
        if (!($order instanceof self) || !$order->isHydrated()) {
            return false;
        }
        if ((string) $order->statut !== self::STATUS_VALIDATED) {
            throw new DomainException('Seules les commandes validées peuvent être expédiées.');
        }

        $order->statut = self::STATUS_SHIPPED;
        $order->update();

        return true;
    }

    private function countForStatus(string $status): int
    {
        return (int) (new self($this->db))->eq('statut', $status)->count();
    }

    private function simplePdo(): SimplePdo
    {
        if (!$this->db instanceof SimplePdo) {
            throw new \LogicException('La création de commande exige une connexion SimplePdo.');
        }

        return $this->db;
    }
}
