<?php

declare(strict_types=1);

namespace App\Model;

use flight\ActiveRecord;

/**
 * @property int    $id
 * @property int    $commande_id
 * @property int    $produit_id
 * @property int    $quantite
 * @property float  $prix_unitaire
 * @property Order  $order
 * @property Product $product
 */
class OrderItem extends ActiveRecord
{
    /** @var array<string,array<mixed>> */
    protected array $relations = [
        'order' => [self::BELONGS_TO, Order::class, 'commande_id'],
        'product' => [self::BELONGS_TO, Product::class, 'produit_id'],
    ];

    /**
     * @param mixed $databaseConnection
     */
    public function __construct($databaseConnection)
    {
        parent::__construct($databaseConnection, 'detail_commande');
    }
}
