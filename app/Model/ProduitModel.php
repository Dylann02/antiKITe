<?php

declare(strict_types=1);

namespace App\Model;

use PDO;
use RuntimeException;

class ProduitModel
{
    /** @var PDO */
    private $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * @return list<array{id:int,name:string,description:?string,image:?string,urlimage:?string,price:float,stock:int,epoque:?string,etat:?string,category:string}>
     */
    public function activeForCatalogue(): array
    {
        $stmt = $this->db->query(
            'SELECT produit.id, produit.nom, produit.description, produit.image, produit.urlimage,
                produit.prix, produit.stock, produit.epoque, produit.etat, categorie.libelle AS category
             FROM produit
             INNER JOIN categorie ON categorie.id = produit.categorie_id
             WHERE produit.actif = 1
             ORDER BY produit.id'
        );
        if ($stmt === false) {
            throw new RuntimeException('Impossible de charger le catalogue.');
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $products = [];
        foreach ($rows as $row) {
            $products[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['nom'],
                'description' => $row['description'] !== null ? (string) $row['description'] : null,
                'image' => $row['image'] !== null ? (string) $row['image'] : null,
                'urlimage' => self::localImagePath(
                    $row['urlimage'] !== null ? (string) $row['urlimage'] : null
                ),
                'price' => (float) $row['prix'],
                'stock' => (int) $row['stock'],
                'epoque' => $row['epoque'] !== null ? (string) $row['epoque'] : null,
                'etat' => $row['etat'] !== null ? (string) $row['etat'] : null,
                'category' => (string) $row['category'],
            ];
        }

        return $products;
    }

    /**
     * @return array<string,mixed>|false
     */
    public function findById(int $id)
    {
        $stmt = $this->db->prepare('SELECT * FROM produit WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function findAll(): array
    {
        $stmt = $this->db->query('SELECT * FROM produit ORDER BY id');
        if ($stmt === false) {
            throw new RuntimeException('Impossible de charger les produits.');
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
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
        $stmt = $this->db->prepare(
            'INSERT INTO produit
                (nom, description, image, urlimage, prix, stock, epoque, etat, categorie_id, actif, created_by)
             VALUES
                (:nom, :description, NULL, :urlimage, :prix, :stock, :epoque, :etat, :categorie_id, 1, :created_by)'
        );
        $stmt->execute([
            'nom' => $name,
            'description' => $description,
            'urlimage' => $imagePath,
            'prix' => $price,
            'stock' => $stock,
            'epoque' => $era,
            'etat' => $condition,
            'categorie_id' => $categoryId,
            'created_by' => $managerId,
        ]);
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
