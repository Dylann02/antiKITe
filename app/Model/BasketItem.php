<?php

declare(strict_types=1);

namespace App\Model;

use flight\ActiveRecord;

/**
 * @property int     $id
 * @property int     $panier_id
 * @property int     $produit_id
 * @property int     $quantite
 * @property Product $product
 */
class BasketItem extends ActiveRecord
{
    /** @var array<string,array<mixed>> */
    protected array $relations = [
        'product' => [self::BELONGS_TO, Product::class, 'produit_id'],
    ];

    /**
     * @param mixed $databaseConnection
     */
    public function __construct($databaseConnection)
    {
        parent::__construct($databaseConnection, 'detail_panier');
    }
}
