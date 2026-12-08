<?php

declare(strict_types=1);

namespace App\Utils;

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
     * @return list<array{id: int, name: string, description: ?string, image: ?string, price: float, stock: int, epoque: ?string, etat: ?string, category: string}>
     */
    public function getActiveProducts(): array
    {
        $products = [];
        foreach ($this->db->fetchAll(
            'SELECT produit.id, produit.nom, produit.description, produit.image,
                    produit.prix, produit.stock, produit.epoque, produit.etat,
                    categorie.libelle AS categorie
             FROM produit
             INNER JOIN categorie ON categorie.id = produit.categorie_id
             WHERE produit.actif = 1
             ORDER BY produit.id'
        ) as $row) {
            $data = is_array($row) ? $row : $row->getData();
            $products[] = [
                'id' => (int) $data['id'],
                'name' => (string) $data['nom'],
                'description' => isset($data['description']) ? (string) $data['description'] : null,
                'image' => isset($data['image']) ? (string) $data['image'] : null,
                'price' => (float) $data['prix'],
                'stock' => (int) $data['stock'],
                'epoque' => isset($data['epoque']) ? (string) $data['epoque'] : null,
                'etat' => isset($data['etat']) ? (string) $data['etat'] : null,
                'category' => (string) $data['categorie'],
            ];
        }

        return $products;
    }
}
