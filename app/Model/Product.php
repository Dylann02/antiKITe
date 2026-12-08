<?php

declare(strict_types=1);

namespace App\Model;

use flight\ActiveRecord;

/**
 * @property int         $id
 * @property string      $nom
 * @property string|null $description
 * @property string|null $image
 * @property string|null $urlimage
 * @property float       $prix
 * @property int         $stock
 * @property string|null $epoque
 * @property string|null $etat
 * @property int         $categorie_id
 * @property int         $actif
 * @property int         $created_by
 * @property string|null $created_at
 * @property Category    $category
 * @property BasketItem[] $basketItems
 * @property OrderItem[]  $orderItems
 */
class Product extends ActiveRecord
{
    /** @var array<string,array<mixed>> */
    protected array $relations = [
        'category' => [self::BELONGS_TO, Category::class, 'categorie_id'],
        'basketItems' => [self::HAS_MANY, BasketItem::class, 'produit_id'],
        'orderItems' => [self::HAS_MANY, OrderItem::class, 'produit_id'],
    ];

    /**
     * @param mixed $databaseConnection
     */
    public function __construct($databaseConnection)
    {
        parent::__construct($databaseConnection, 'produit');
    }

    /**
     * @return list<array{id:int,name:string,description:?string,image:?string,urlimage:?string,price:float,stock:int,epoque:?string,etat:?string,category:string}>
     */
    public function activeForCatalogue(): array
    {
        $products = [];
        $query = new self($this->getDatabaseConnection());
        foreach ($query->with('category')->eq('actif', 1)->orderByColumn('id')->findAll() as $product) {
            if (!$product instanceof self) {
                continue;
            }

            $category = $product->category;
            if (!$category instanceof Category || !$category->isHydrated()) {
                continue;
            }

            $data = $product->getData();
            $categoryData = $category->getData();
            $products[] = [
                'id' => (int) $data['id'],
                'name' => (string) $data['nom'],
                'description' => isset($data['description']) ? (string) $data['description'] : null,
                'image' => isset($data['image']) ? (string) $data['image'] : null,
                'urlimage' => self::localImagePath(
                    isset($data['urlimage']) ? (string) $data['urlimage'] : null
                ),
                'price' => (float) $data['prix'],
                'stock' => (int) $data['stock'],
                'epoque' => isset($data['epoque']) ? (string) $data['epoque'] : null,
                'etat' => isset($data['etat']) ? (string) $data['etat'] : null,
                'category' => (string) $categoryData['libelle'],
            ];
        }

        return $products;
    }

    public function createForManager(
        string $name,
        int $categoryId,
        ?string $era,
        ?string $condition,
        float $price,
        int $stock,
        ?string $description,
        int $managerId,
        ?string $imagePath = null
    ): void {
        $this->copyFrom([
            'nom' => $name,
            'description' => $description,
            'image' => null,
            'urlimage' => $imagePath,
            'prix' => $price,
            'stock' => $stock,
            'epoque' => $era,
            'etat' => $condition,
            'categorie_id' => $categoryId,
            'actif' => 1,
            'created_by' => $managerId,
        ])->insert();
    }

    public static function localImagePath(?string $path): ?string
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
