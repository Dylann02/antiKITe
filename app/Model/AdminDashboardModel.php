<?php

declare(strict_types=1);

namespace App\Model;

use PDO;
use RuntimeException;

class AdminDashboardModel
{
    /** @var PDO */
    private $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * @return array{
     *     metrics:array{revenue:float,orderCount:int,pendingCount:int,validatedCount:int,shippedCount:int,activeProductCount:int,categoryCount:int,uniquePieceCount:int},
     *     recentOrders:list<array{id:int,reference:string,customer:string,manager:string,city:string,date:string,status:string,total:float}>,
     *     categorySales:list<array{name:string,revenue:float,percentage:int}>,
     *     updatedAt:string
     * }
     */
    public function getOverview(): array
    {
        $countsQuery = $this->db->prepare(
            'SELECT COUNT(*) AS order_count,
                SUM(CASE WHEN statut = ? THEN 1 ELSE 0 END) AS pending_count,
                SUM(CASE WHEN statut = ? THEN 1 ELSE 0 END) AS validated_count,
                SUM(CASE WHEN statut = ? THEN 1 ELSE 0 END) AS shipped_count
             FROM commande'
        );
        $countsQuery->execute([
            CommandeModel::STATUS_PENDING,
            CommandeModel::STATUS_VALIDATED,
            CommandeModel::STATUS_SHIPPED,
        ]);
        $counts = $countsQuery->fetch(PDO::FETCH_ASSOC) ?: [];

        $revenueQuery = $this->db->prepare(
            'SELECT COALESCE(SUM(total), 0) AS revenue FROM commande WHERE statut IN (?, ?)'
        );
        $revenueQuery->execute([CommandeModel::STATUS_VALIDATED, CommandeModel::STATUS_SHIPPED]);
        $revenue = $revenueQuery->fetch(PDO::FETCH_ASSOC) ?: [];
        $inventoryQuery = $this->db->query(
            'SELECT SUM(CASE WHEN deleted_at IS NULL AND actif = 1 THEN 1 ELSE 0 END) AS active_product_count,
                SUM(CASE WHEN deleted_at IS NULL AND actif = 1 AND stock = 1 THEN 1 ELSE 0 END) AS unique_piece_count
             FROM produit'
        );
        if ($inventoryQuery === false) {
            throw new RuntimeException('Impossible de charger les statistiques de stock.');
        }
        $inventory = $inventoryQuery->fetch(PDO::FETCH_ASSOC) ?: [];
        $categoryCountQuery = $this->db->query('SELECT COUNT(*) FROM categorie');
        if ($categoryCountQuery === false) {
            throw new RuntimeException('Impossible de compter les catégories.');
        }
        $categoryCount = (int) $categoryCountQuery->fetchColumn();

        $ordersQuery = $this->db->query(
            'SELECT commande.id, commande.date_commande, commande.statut, commande.total,
                client.prenom AS client_first_name, client.nom AS client_last_name,
                gestionnaire.prenom AS manager_first_name, gestionnaire.nom AS manager_last_name,
                adresse.ville AS city
             FROM commande
             LEFT JOIN users AS client ON client.id = commande.user_id
             LEFT JOIN users AS gestionnaire ON gestionnaire.id = commande.gestionnaire_id
             LEFT JOIN adresse ON adresse.id = commande.adresse_id
             ORDER BY commande.id DESC
             LIMIT 5'
        );
        if ($ordersQuery === false) {
            throw new RuntimeException('Impossible de charger les dernières commandes.');
        }
        $orders = $ordersQuery->fetchAll(PDO::FETCH_ASSOC);
        $recentOrders = [];
        foreach ($orders as $row) {
            $dateValue = (string) ($row['date_commande'] ?? '');
            $timestamp = strtotime($dateValue);
            $id = (int) $row['id'];
            $recentOrders[] = [
                'id' => $id,
                'reference' => '#CMD-' . str_pad((string) $id, 3, '0', STR_PAD_LEFT),
                'customer' => trim(
                    (string) ($row['client_first_name'] ?? '') . ' ' . (string) ($row['client_last_name'] ?? '')
                ),
                'manager' => trim(
                    (string) ($row['manager_first_name'] ?? '') . ' ' . (string) ($row['manager_last_name'] ?? '')
                ),
                'city' => (string) ($row['city'] ?? ''),
                'date' => $timestamp === false ? $dateValue : date('d/m/Y', $timestamp),
                'status' => (string) $row['statut'],
                'total' => (float) $row['total'],
            ];
        }

        $categoryQuery = $this->db->prepare(
            'SELECT categorie.libelle AS name,
                SUM(detail_commande.quantite * detail_commande.prix_unitaire) AS revenue
             FROM commande
             INNER JOIN detail_commande ON detail_commande.commande_id = commande.id
             INNER JOIN produit ON produit.id = detail_commande.produit_id
             INNER JOIN categorie ON categorie.id = produit.categorie_id
             WHERE commande.statut IN (?, ?)
             GROUP BY categorie.id, categorie.libelle
             ORDER BY revenue DESC, categorie.libelle ASC'
        );
        $categoryQuery->execute([CommandeModel::STATUS_VALIDATED, CommandeModel::STATUS_SHIPPED]);
        $categoryRows = $categoryQuery->fetchAll(PDO::FETCH_ASSOC);
        $categoryRevenueTotal = array_sum(array_map(
            static function (array $row): float {
                return (float) ($row['revenue'] ?? 0);
            },
            $categoryRows
        ));
        $categorySales = [];
        foreach ($categoryRows as $row) {
            $categoryRevenue = (float) ($row['revenue'] ?? 0);
            $categorySales[] = [
                'name' => (string) $row['name'],
                'revenue' => $categoryRevenue,
                'percentage' => $categoryRevenueTotal > 0
                    ? (int) round($categoryRevenue / $categoryRevenueTotal * 100)
                    : 0,
            ];
        }

        return [
            'metrics' => [
                'revenue' => (float) ($revenue['revenue'] ?? 0),
                'orderCount' => (int) ($counts['order_count'] ?? 0),
                'pendingCount' => (int) ($counts['pending_count'] ?? 0),
                'validatedCount' => (int) ($counts['validated_count'] ?? 0),
                'shippedCount' => (int) ($counts['shipped_count'] ?? 0),
                'activeProductCount' => (int) ($inventory['active_product_count'] ?? 0),
                'categoryCount' => $categoryCount,
                'uniquePieceCount' => (int) ($inventory['unique_piece_count'] ?? 0),
            ],
            'recentOrders' => $recentOrders,
            'categorySales' => $categorySales,
            'updatedAt' => date('d/m/Y H:i'),
        ];
    }
}
