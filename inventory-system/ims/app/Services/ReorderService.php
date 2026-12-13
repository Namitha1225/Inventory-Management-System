<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

final class ReorderService
{
    public function __construct(private PDO $pdo)
    {
    }

    public function suggestions(int|array|null $locationId = null): array
    {
        $sql = 'SELECT p.id AS product_id, p.sku, p.name, p.supplier_id, sp.name AS supplier,
                       sp.lead_time_days, l.id AS location_id, l.name AS location,
                       COALESCE(SUM(s.quantity_on_hand), 0) AS on_hand,
                       COALESCE(SUM(s.quantity_reserved), 0) AS reserved,
                       COALESCE(rr.reorder_point, p.reorder_point) AS threshold_value,
                       COALESCE(rr.reorder_qty, p.reorder_qty) AS reorder_qty,
                       COALESCE(d.sold_30d, 0) AS sold_30d
                FROM products p
                JOIN suppliers sp ON sp.id = p.supplier_id AND sp.is_active = 1
                CROSS JOIN locations l
                LEFT JOIN inventory_reorder_rules rr ON rr.product_id = p.id AND rr.location_id = l.id
                LEFT JOIN inventory_stock s ON s.product_id = p.id AND s.location_id = l.id
                LEFT JOIN (
                    SELECT product_id, location_id, SUM(-quantity_change) AS sold_30d
                    FROM stock_movements
                    WHERE type = "SALE" AND quantity_change < 0
                      AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                    GROUP BY product_id, location_id
                ) d ON d.product_id = p.id AND d.location_id = l.id
                WHERE p.is_active = 1 AND l.is_active = 1';
        $params = [];
        if (is_int($locationId)) {
            $sql .= ' AND l.id = ?';
            $params[] = $locationId;
        } elseif (is_array($locationId)) {
            if (!$locationId) {
                return [];
            }
            $sql .= ' AND l.id IN (' . implode(',', array_fill(0, count($locationId), '?')) . ')';
            array_push($params, ...array_map('intval', $locationId));
        }
        $sql .= ' GROUP BY p.id, p.sku, p.name, p.supplier_id, sp.name, sp.lead_time_days,
                          l.id, l.name, rr.reorder_point, p.reorder_point, rr.reorder_qty,
                          p.reorder_qty, d.sold_30d
                  HAVING (on_hand - reserved) <= threshold_value
                  ORDER BY l.name, sp.name, p.name';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $suggestions = $stmt->fetchAll();
        foreach ($suggestions as &$suggestion) {
            $available = (int)$suggestion['on_hand'] - (int)$suggestion['reserved'];
            $dailyDemand = (float)$suggestion['sold_30d'] / 30;
            $target = (int)ceil($dailyDemand * ((int)$suggestion['lead_time_days'] + 30));
            $suggestion['available'] = $available;
            $suggestion['daily_demand'] = round($dailyDemand, 2);
            $suggestion['suggested_qty'] = max(
                (int)$suggestion['reorder_qty'],
                $target - $available
            );
        }
        unset($suggestion);
        return $suggestions;
    }

    public function createDrafts(array $suggestions, int $userId): int
    {
        if (!$suggestions) {
            throw new RuntimeException('There are no low-stock items to reorder.');
        }
        $groups = [];
        foreach ($suggestions as $row) {
            $key = (int)$row['supplier_id'] . ':' . (int)$row['location_id'];
            $groups[$key]['supplier_id'] = (int)$row['supplier_id'];
            $groups[$key]['location_id'] = (int)$row['location_id'];
            $groups[$key]['items'][] = $row;
        }

        $created = 0;
        $this->pdo->beginTransaction();
        try {
            foreach ($groups as $group) {
                $existing = $this->pdo->prepare(
                    "SELECT id FROM purchase_orders
                     WHERE supplier_id = ? AND location_id = ? AND status = 'Draft'
                     ORDER BY id DESC LIMIT 1 FOR UPDATE"
                );
                $existing->execute([$group['supplier_id'], $group['location_id']]);
                $orderId = $existing->fetchColumn();
                if (!$orderId) {
                    $this->pdo->prepare(
                        'INSERT INTO purchase_orders (po_number, supplier_id, location_id, status, created_by)
                         VALUES (?, ?, ?, "Draft", ?)'
                    )->execute([
                        'PO-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3))),
                        $group['supplier_id'],
                        $group['location_id'],
                        $userId,
                    ]);
                    $orderId = (int)$this->pdo->lastInsertId();
                    $created++;
                }

                foreach ($group['items'] as $item) {
                    $product = $this->pdo->prepare('SELECT unit_cost FROM products WHERE id = ?');
                    $product->execute([(int)$item['product_id']]);
                    $unitCost = $product->fetchColumn();
                    $line = $this->pdo->prepare(
                        'INSERT INTO purchase_order_items
                         (purchase_order_id, product_id, quantity_ordered, unit_cost)
                         VALUES (?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE quantity_ordered = GREATEST(quantity_ordered, ?)'
                    );
                    $suggested = (int)$item['suggested_qty'];
                    $line->execute([$orderId, (int)$item['product_id'], $suggested, $unitCost, $suggested]);
                }
            }
            $this->pdo->commit();
            return $created;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }
}
