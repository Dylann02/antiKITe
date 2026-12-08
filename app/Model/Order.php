<?php

declare(strict_types=1);

namespace App\Model;

use DomainException;
use flight\ActiveRecord;
use flight\database\DatabaseInterface;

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

    /** @var array<string,array<mixed>> */
    protected array $relations = [
        'customer' => [self::BELONGS_TO, User::class, 'user_id'],
        'address' => [self::BELONGS_TO, Address::class, 'adresse_id'],
        'manager' => [self::BELONGS_TO, User::class, 'gestionnaire_id'],
        'items' => [self::HAS_MANY, OrderItem::class, 'commande_id'],
    ];

    /**
     * @param mixed $databaseConnection
     */
    public function __construct($databaseConnection)
    {
        parent::__construct($databaseConnection, 'commande');
    }

    /**
     * @return array{
     *     pendingCount:int,
     *     validatedCount:int,
     *     shippedCount:int,
     *     recentOrders:list<array{id:int,reference:string,customer:string,city:string,date:string,total:float,status:string,canValidate:bool}>
     * }
     */
    public function managerOverview(): array
    {
        $recentOrders = [];
        $orders = (new self($this->getDatabaseConnection()))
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
            ];
        }

        $connection = $this->getDatabaseConnection();
        return [
            'pendingCount' => $this->countForStatus($connection, self::STATUS_PENDING),
            'validatedCount' => $this->countForStatus($connection, self::STATUS_VALIDATED),
            'shippedCount' => $this->countForStatus($connection, self::STATUS_SHIPPED),
            'recentOrders' => $recentOrders,
        ];
    }

    public function validateForManager(int $orderId, int $managerId): bool
    {
        $order = (new self($this->getDatabaseConnection()))->find($orderId);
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

    private function countForStatus(DatabaseInterface $connection, string $status): int
    {
        return (int) (new self($connection))->eq('statut', $status)->count();
    }
}
