<?php

declare(strict_types=1);

namespace App\Model;

use flight\ActiveRecord;

/**
 * @property int    $id
 * @property string $libelle
 * @property Product[] $products
 */
class Category extends ActiveRecord
{
    /** @var array<string,array<mixed>> */
    protected array $relations = [
        'products' => [self::HAS_MANY, Product::class, 'categorie_id'],
    ];

    /**
     * @param mixed $databaseConnection
     */
    public function __construct($databaseConnection)
    {
        parent::__construct($databaseConnection, 'categorie');
    }

    /**
     * @return list<array{id:int,libelle:string}>
     */
    public function allForSelect(): array
    {
        $categories = [];
        foreach ($this->orderByColumn('libelle')->findAll() as $category) {
            if (!$category instanceof self) {
                continue;
            }

            $categories[] = [
                'id' => (int) $category->id,
                'libelle' => (string) $category->libelle,
            ];
        }

        return $categories;
    }
}
