<?php

declare(strict_types=1);

namespace App\Model;

use DomainException;
use PDO;
use RuntimeException;
use Throwable;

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
    public function activeForCatalogue(?int $categoryId = null, ?string $state = null): array
    {
        $conditions = ['produit.actif = 1'];
        $parameters = [];
        if ($categoryId !== null) {
            $conditions[] = 'produit.categorie_id = :category_id';
            $parameters['category_id'] = $categoryId;
        }
        if ($state !== null && $state !== '') {
            $conditions[] = 'produit.etat = :state';
            $parameters['state'] = $state;
        }

        $stmt = $this->db->prepare(
            'SELECT produit.id, produit.nom, produit.description, produit.image, produit.urlimage,
                produit.prix, produit.stock, produit.epoque, produit.etat, categorie.libelle AS category
             FROM produit
             INNER JOIN categorie ON categorie.id = produit.categorie_id
             WHERE ' . implode(' AND ', $conditions) . '
             ORDER BY produit.id'
        );
        $stmt->execute($parameters);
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
     * @return list<string>
     */
    public function statesForCatalogue(): array
    {
        $stmt = $this->db->query(
            "SELECT DISTINCT etat FROM produit
             WHERE actif = 1 AND etat IS NOT NULL AND TRIM(etat) <> ''
             ORDER BY etat"
        );
        if ($stmt === false) {
            throw new RuntimeException('Impossible de charger les états du catalogue.');
        }

        return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * @return array{id:int,name:string,description:?string,image:?string,urlimage:?string,price:float,stock:int,epoque:?string,etat:?string,category:string}|null
     */
    public function findActiveById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT produit.id, produit.nom, produit.description, produit.image, produit.urlimage,
                produit.prix, produit.stock, produit.epoque, produit.etat, categorie.libelle AS category
             FROM produit
             INNER JOIN categorie ON categorie.id = produit.categorie_id
             WHERE produit.id = :id AND produit.actif = 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }

        return [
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

    /**
     * @return array<string,mixed>|false
     */
    public function findById(int $id)
    {
        $stmt = $this->db->prepare('SELECT * FROM produit WHERE id = :id AND deleted_at IS NULL');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<string,mixed>|false
     */
    public function findForManager(int $id)
    {
        $stmt = $this->db->prepare(
            'SELECT id, nom, description, urlimage, prix, stock, epoque, etat, categorie_id
             FROM produit WHERE id = :id AND actif = 1'
        );
        $stmt->execute(['id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function findAll(): array
    {
        $stmt = $this->db->query('SELECT * FROM produit WHERE deleted_at IS NULL ORDER BY id');
        if ($stmt === false) {
            throw new RuntimeException('Impossible de charger les produits.');
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return list<array{id:int,name:string,deletedAt:?string,hasOrders:bool}>
     */
    public function findAllForAdmin(): array
    {
        $stmt = $this->db->query(
            'SELECT produit.id, produit.nom, produit.deleted_at,
                EXISTS (
                    SELECT 1 FROM detail_commande
                    WHERE detail_commande.produit_id = produit.id
                ) AS has_orders
             FROM produit
             ORDER BY produit.id'
        );
        if ($stmt === false) {
            throw new RuntimeException('Impossible de charger les produits pour l’administration.');
        }

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $products = [];
        foreach ($rows as $row) {
            $products[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['nom'],
                'deletedAt' => $row['deleted_at'] !== null ? (string) $row['deleted_at'] : null,
                'hasOrders' => (bool) $row['has_orders'],
            ];
        }

        return $products;
    }

    public function softDelete(int $id): bool
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                'UPDATE produit SET deleted_at = CURRENT_TIMESTAMP
                 WHERE id = :id AND deleted_at IS NULL'
            );
            $stmt->execute(['id' => $id]);
            if ($stmt->rowCount() === 0) {
                $this->db->commit();
                return false;
            }

            $cartItems = $this->db->prepare('DELETE FROM detail_panier WHERE produit_id = :id');
            $cartItems->execute(['id' => $id]);
            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function hardDelete(int $id, int $adminId): bool
    {
        $this->db->beginTransaction();
        try {
            $product = $this->db->prepare('SELECT id, nom FROM produit WHERE id = :id');
            $product->execute(['id' => $id]);
            $productRow = $product->fetch(PDO::FETCH_ASSOC);
            if (!is_array($productRow)) {
                $this->db->commit();
                return false;
            }

            $orders = $this->db->prepare(
                'SELECT 1 FROM detail_commande WHERE produit_id = :id LIMIT 1'
            );
            $orders->execute(['id' => $id]);
            if ($orders->fetchColumn() !== false) {
                throw new DomainException(
                    'Ce produit figure dans une commande et doit être conservé pour l’historique.'
                );
            }

            $cartItems = $this->db->prepare('DELETE FROM detail_panier WHERE produit_id = :id');
            $cartItems->execute(['id' => $id]);
            (new AuditLogModel($this->db))->recordProductDeletion(
                $adminId,
                $id,
                (string) $productRow['nom'],
                false
            );
            $delete = $this->db->prepare('DELETE FROM produit WHERE id = :id');
            $delete->execute(['id' => $id]);
            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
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

    public function updateForManager(
        int $productId,
        string $name,
        int $categoryId,
        ?string $era,
        ?string $condition,
        float $price,
        int $stock,
        ?string $description,
        ?string $imagePath
    ): bool {
        $stmt = $this->db->prepare(
            'UPDATE produit SET nom = :nom, description = :description,
                urlimage = COALESCE(:urlimage, urlimage), prix = :prix, stock = :stock,
                epoque = :epoque, etat = :etat, categorie_id = :categorie_id
             WHERE id = :id AND actif = 1'
        );
        $stmt->execute([
            'id' => $productId,
            'nom' => $name,
            'description' => $description,
            'urlimage' => $imagePath,
            'prix' => $price,
            'stock' => $stock,
            'epoque' => $era,
            'etat' => $condition,
            'categorie_id' => $categoryId,
        ]);

        return $stmt->rowCount() > 0;
    }

    /**
     * @return 'deleted'|'archived'|false
     */
    public function deleteForManager(int $productId, int $managerId)
    {
        $this->db->beginTransaction();
        try {
            $exists = $this->db->prepare('SELECT id, nom FROM produit WHERE id = :id AND actif = 1');
            $exists->execute(['id' => $productId]);
            $product = $exists->fetch(PDO::FETCH_ASSOC);
            if (!is_array($product)) {
                $this->db->commit();
                return false;
            }

            $removeFromBaskets = $this->db->prepare('DELETE FROM detail_panier WHERE produit_id = :id');
            $removeFromBaskets->execute(['id' => $productId]);

            $orderLines = $this->db->prepare(
                'SELECT COUNT(*) FROM detail_commande WHERE produit_id = :id'
            );
            $orderLines->execute(['id' => $productId]);
            if ((int) $orderLines->fetchColumn() > 0) {
                $archive = $this->db->prepare('UPDATE produit SET actif = 0 WHERE id = :id');
                $archive->execute(['id' => $productId]);
                (new AuditLogModel($this->db))->recordProductDeletion(
                    $managerId,
                    $productId,
                    (string) $product['nom'],
                    true
                );
                $this->db->commit();
                return 'archived';
            }

            (new AuditLogModel($this->db))->recordProductDeletion(
                $managerId,
                $productId,
                (string) $product['nom'],
                false
            );
            $delete = $this->db->prepare('DELETE FROM produit WHERE id = :id');
            $delete->execute(['id' => $productId]);
            $this->db->commit();

            return 'deleted';
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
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
