<?php

declare(strict_types=1);

namespace App\Utils;

use App\Model\Order;
use flight\database\SimplePdo;
use flight\util\Collection;

final class AdminDashboardService
{
    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /**
     * @return array{
     *     metrics:array{revenue:float,orderCount:int,pendingCount:int,validatedCount:int,shippedCount:int,activeProductCount:int,categoryCount:int,uniquePieceCount:int},
     *     recentOrders:list<array{reference:string,customer:string,manager:string,city:string,date:string,status:string,total:float}>,
     *     categorySales:list<array{name:string,revenue:float,percentage:int}>,
     *     updatedAt:string
     * }
     */
    public function getOverview(): array
    {
        $statusCounts = $this->db->fetchRow(
            'SELECT COUNT(*) AS order_count,
                SUM(CASE WHEN statut = ? THEN 1 ELSE 0 END) AS pending_count,
                SUM(CASE WHEN statut = ? THEN 1 ELSE 0 END) AS validated_count,
                SUM(CASE WHEN statut = ? THEN 1 ELSE 0 END) AS shipped_count
             FROM commande',
            [Order::STATUS_PENDING, Order::STATUS_VALIDATED, Order::STATUS_SHIPPED]
        );
        $statusData = $statusCounts === null ? [] : $statusCounts->getData();

        $revenueRow = $this->db->fetchRow(
            'SELECT COALESCE(SUM(total), 0) AS revenue
             FROM commande
             WHERE statut IN (?, ?)',
            [Order::STATUS_VALIDATED, Order::STATUS_SHIPPED]
        );
        $revenueData = $revenueRow === null ? [] : $revenueRow->getData();

        $inventoryRow = $this->db->fetchRow(
            'SELECT SUM(CASE WHEN actif = 1 THEN 1 ELSE 0 END) AS active_product_count,
                SUM(CASE WHEN actif = 1 AND stock = 1 THEN 1 ELSE 0 END) AS unique_piece_count
             FROM produit'
        );
        $inventoryData = $inventoryRow === null ? [] : $inventoryRow->getData();

        $categoryCountRow = $this->db->fetchRow('SELECT COUNT(*) AS category_count FROM categorie');
        $categoryCountData = $categoryCountRow === null ? [] : $categoryCountRow->getData();

        $recentOrders = [];
        foreach ($this->db->fetchAll(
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
        ) as $row) {
            $data = $this->rowData($row);
            $dateValue = (string) ($data['date_commande'] ?? '');
            $timestamp = strtotime($dateValue);
            $recentOrders[] = [
                'reference' => '#CMD-' . str_pad((string) ($data['id'] ?? ''), 3, '0', STR_PAD_LEFT),
                'customer' => trim(
                    (string) ($data['client_first_name'] ?? '') . ' ' . (string) ($data['client_last_name'] ?? '')
                ),
                'manager' => trim(
                    (string) ($data['manager_first_name'] ?? '') . ' ' . (string) ($data['manager_last_name'] ?? '')
                ),
                'city' => (string) ($data['city'] ?? ''),
                'date' => $timestamp === false ? $dateValue : date('d/m/Y', $timestamp),
                'status' => (string) ($data['statut'] ?? ''),
                'total' => (float) ($data['total'] ?? 0),
            ];
        }

        $categorySales = [];
        $categoryRows = $this->db->fetchAll(
            'SELECT categorie.libelle AS name,
                SUM(detail_commande.quantite * detail_commande.prix_unitaire) AS revenue
             FROM commande
             INNER JOIN detail_commande ON detail_commande.commande_id = commande.id
             INNER JOIN produit ON produit.id = detail_commande.produit_id
             INNER JOIN categorie ON categorie.id = produit.categorie_id
             WHERE commande.statut IN (?, ?)
             GROUP BY categorie.id, categorie.libelle
             ORDER BY revenue DESC, categorie.libelle ASC',
            [Order::STATUS_VALIDATED, Order::STATUS_SHIPPED]
        );
        $categoryRevenueTotal = 0.0;
        foreach ($categoryRows as $row) {
            $data = $this->rowData($row);
            $categoryRevenueTotal += (float) ($data['revenue'] ?? 0);
        }
        foreach ($categoryRows as $row) {
            $data = $this->rowData($row);
            $categoryRevenue = (float) ($data['revenue'] ?? 0);
            $categorySales[] = [
                'name' => (string) ($data['name'] ?? ''),
                'revenue' => $categoryRevenue,
                'percentage' => $categoryRevenueTotal > 0
                    ? (int) round($categoryRevenue / $categoryRevenueTotal * 100)
                    : 0,
            ];
        }

        return [
            'metrics' => [
                'revenue' => (float) ($revenueData['revenue'] ?? 0),
                'orderCount' => (int) ($statusData['order_count'] ?? 0),
                'pendingCount' => (int) ($statusData['pending_count'] ?? 0),
                'validatedCount' => (int) ($statusData['validated_count'] ?? 0),
                'shippedCount' => (int) ($statusData['shipped_count'] ?? 0),
                'activeProductCount' => (int) ($inventoryData['active_product_count'] ?? 0),
                'categoryCount' => (int) ($categoryCountData['category_count'] ?? 0),
                'uniquePieceCount' => (int) ($inventoryData['unique_piece_count'] ?? 0),
            ],
            'recentOrders' => $recentOrders,
            'categorySales' => $categorySales,
            'updatedAt' => date('d/m/Y H:i'),
        ];
    }

    /**
     * @param Collection|array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function rowData($row): array
    {
        return $row instanceof Collection ? $row->getData() : $row;
    }
}
