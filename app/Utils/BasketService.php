<?php

declare(strict_types=1);

namespace App\Utils;

use App\Model\Basket;
use flight\database\SimplePdo;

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
     *     shippingCost: float,
     *     total: float,
     *     address: ?array{nom: string, prenom: string, telephone: ?string, rue: string, ville: string, code_postal: string, pays: string}
     * }
     */
    public function getForUser(int $userId): array
    {
        return (new Basket($this->db))->pageDataForUser($userId);
    }

    public function addItem(int $userId, int $productId): void
    {
        (new Basket($this->db))->addProduct($userId, $productId);
    }

    public function setQuantity(int $userId, int $productId, int $quantity): void
    {
        (new Basket($this->db))->changeProductQuantity($userId, $productId, $quantity);
    }

    public function removeItem(int $userId, int $productId): void
    {
        (new Basket($this->db))->removeProduct($userId, $productId);
    }
}
