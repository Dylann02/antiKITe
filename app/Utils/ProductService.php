<?php

declare(strict_types=1);

namespace App\Utils;

use App\Model\Product;
use flight\database\SimplePdo;

final class ProductService
{
    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /**
     * @return list<array{id: int, name: string, description: ?string, image: ?string, urlimage: ?string, price: float, stock: int, epoque: ?string, etat: ?string, category: string}>
     */
    public function getActiveProducts(): array
    {
        return (new Product($this->db))->activeForCatalogue();
    }
}
