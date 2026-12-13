<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class DashboardModel
{
    public function __construct(private PDO $pdo)
    {
    }

    public function metrics(?int $locationId = null): array
    {
        $scope = $locationId === null ? '' : ' AND s.location_id = ?';
        $params = $locationId === null ? [] : [$locationId];
        $stock = $this->pdo->prepare(
            'SELECT COALESCE(SUM((s.quantity_on_hand - s.quantity_reserved) * p.unit_cost), 0) AS inventory_value,
                    COALESCE(SUM(s.quantity_on_hand), 0) AS total_on_hand
             FROM inventory_stock s
             JOIN products p ON p.id = s.product_id
             LEFT JOIN inventory_reorder_rules rr
                ON rr.product_id = s.product_id AND rr.location_id = s.location_id
             WHERE p.is_active = 1' . $scope
        );
        $stock->execute($params);
        $metrics = $stock->fetch();
        $catalog = $this->pdo->query(
            'SELECT COUNT(*) AS total_products, COUNT(DISTINCT category_id) AS active_categories
             FROM products WHERE is_active = 1'
        )->fetch();
        $metrics['total_products'] = (int)$catalog['total_products'];
        $metrics['active_categories'] = (int)$catalog['active_categories'];
        $metrics['low_stock_count'] = count($this->lowStock($locationId));

        $ordersSql = "SELECT COUNT(*) FROM sales_orders WHERE status IN ('Pending','Confirmed','Picking','Packing')" .
            ($locationId === null ? '' : ' AND location_id = ?');
        $orders = $this->pdo->prepare($ordersSql);
        $orders->execute($locationId === null ? [] : [$locationId]);
        $metrics['pending_orders'] = (int)$orders->fetchColumn();
        $expiringSql = 'SELECT COUNT(*) FROM inventory_stock s
             JOIN product_batches b ON b.id = s.batch_id
             WHERE s.quantity_on_hand > 0 AND b.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)' .
            ($locationId === null ? '' : ' AND s.location_id = ?');
        $expiringStmt = $this->pdo->prepare($expiringSql);
        $expiringStmt->execute($locationId === null ? [] : [$locationId]);
        $metrics['expiring_batches'] = (int)$expiringStmt->fetchColumn();
        foreach (['inventory_value', 'low_stock_count', 'total_on_hand'] as $key) {
            $metrics[$key] = (float)$metrics[$key];
        }
        return $metrics;
    }

    public function revenueCogsByMonth(?array $locationIds = null): array
    {
        if ($locationIds === []) {
            return [];
        }
        $locationFilter = $locationIds === null ? '' :
            ' AND so.location_id IN (' . implode(',', array_fill(0, count($locationIds), '?')) . ')';
        $stmt = $this->pdo->prepare(
            "SELECT DATE_FORMAT(so.shipped_at, '%Y-%m') AS month,
                    SUM(soi.quantity * soi.unit_price) AS revenue,
                    SUM(soi.quantity * soi.unit_cost) AS cogs
             FROM sales_orders so
             JOIN sales_order_items soi ON soi.sales_order_id = so.id
             WHERE so.status IN ('Shipped','Delivered')
               AND so.shipped_at >= DATE_SUB(CURDATE(), INTERVAL 11 MONTH)" . $locationFilter . "
             GROUP BY DATE_FORMAT(so.shipped_at, '%Y-%m')
             ORDER BY month"
        );
        $stmt->execute($locationIds ?? []);
        return $stmt->fetchAll();
    }

    public function lowStock(?int $locationId = null): array
    {
        $sql = 'SELECT p.id, p.sku, p.name, p.supplier_id, sp.name AS supplier,
                       l.id AS location_id, l.name AS location,
                       COALESCE(SUM(s.quantity_on_hand), 0) AS on_hand,
                       COALESCE(SUM(s.quantity_reserved), 0) AS reserved,
                       COALESCE(rr.reorder_point, p.reorder_point) AS threshold_value,
                       COALESCE(rr.reorder_qty, p.reorder_qty) AS reorder_qty
                FROM products p
                JOIN suppliers sp ON sp.id = p.supplier_id
                CROSS JOIN locations l
                LEFT JOIN inventory_reorder_rules rr ON rr.product_id = p.id AND rr.location_id = l.id
                LEFT JOIN inventory_stock s ON s.product_id = p.id AND s.location_id = l.id
                WHERE p.is_active = 1 AND l.is_active = 1';
        $params = [];
        if ($locationId !== null) {
            $sql .= ' AND l.id = ?';
            $params[] = $locationId;
        }
        $sql .= ' GROUP BY p.id, p.sku, p.name, p.supplier_id, sp.name, l.id, l.name,
                          rr.reorder_point, p.reorder_point, rr.reorder_qty, p.reorder_qty
                  HAVING (on_hand - reserved) <= threshold_value
                  ORDER BY l.name, sp.name, p.name';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function expiringBatches(?int $locationId = null): array
    {
        $sql = 'SELECT p.name, p.sku, l.name AS location, b.batch_number, b.expiry_date,
                    s.quantity_on_hand
             FROM inventory_stock s
             JOIN products p ON p.id = s.product_id
             JOIN locations l ON l.id = s.location_id
             JOIN product_batches b ON b.id = s.batch_id
             WHERE s.quantity_on_hand > 0
               AND b.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)' .
            ($locationId === null ? '' : ' AND s.location_id = ?') .
            ' ORDER BY b.expiry_date, p.name';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($locationId === null ? [] : [$locationId]);
        return $stmt->fetchAll();
    }
}
