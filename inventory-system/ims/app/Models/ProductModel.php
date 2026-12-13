<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class ProductModel
{
    public function __construct(private PDO $pdo)
    {
    }

    public function all(
        ?int $locationId = null,
        string $search = '',
        ?int $categoryId = null,
        string $status = 'all',
        string $sort = 'name'
    ): array
    {
        $where = ['p.is_active = 1'];
        $params = [];
        $stockJoin = 's.product_id = p.id';
        if ($locationId !== null) {
            $stockJoin .= ' AND s.location_id = ?';
            $params[] = $locationId;
        }
        if ($search !== '') {
            $where[] = '(p.sku LIKE ? OR p.name LIKE ? OR p.barcode = ?)';
            $params[] = '%' . $search . '%';
            $params[] = '%' . $search . '%';
            $params[] = $search;
        }
        if ($categoryId !== null) {
            $where[] = 'p.category_id = ?';
            $params[] = $categoryId;
        }
        $having = match ($status) {
            'in_stock' => 'HAVING quantity_on_hand > p.reorder_point',
            'low_stock' => 'HAVING quantity_on_hand > 0 AND quantity_on_hand <= p.reorder_point',
            'out_of_stock' => 'HAVING quantity_on_hand = 0',
            default => '',
        };
        $orderBy = [
            'name' => 'p.name ASC, p.sku ASC',
            'sku' => 'p.sku ASC',
            'price_low' => 'p.selling_price ASC, p.name ASC',
            'price_high' => 'p.selling_price DESC, p.name ASC',
            'stock_low' => 'quantity_on_hand ASC, p.name ASC',
            'stock_high' => 'quantity_on_hand DESC, p.name ASC',
        ][$sort] ?? 'p.name ASC, p.sku ASC';
        $stmt = $this->pdo->prepare(
            'SELECT p.id, p.sku, p.name, p.description, p.unit_cost, p.selling_price,
                    p.reorder_point, p.reorder_qty,
                    p.barcode, p.qr_code_data, p.track_serial, p.track_batch,
                    c.name AS category, sp.name AS supplier,
                    COALESCE(SUM(s.quantity_on_hand), 0) AS quantity_on_hand,
                    COALESCE(SUM(s.quantity_reserved), 0) AS quantity_reserved
             FROM products p
             JOIN categories c ON c.id = p.category_id
             JOIN suppliers sp ON sp.id = p.supplier_id
             LEFT JOIN inventory_stock s ON ' . $stockJoin . '
             WHERE ' . implode(' AND ', $where) . '
             GROUP BY p.id, c.name, sp.name
             ' . $having . '
             ORDER BY ' . $orderBy
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function find(int $id): array|false
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.*, c.name AS category, sp.name AS supplier
             FROM products p
             JOIN categories c ON c.id = p.category_id
             JOIN suppliers sp ON sp.id = p.supplier_id
             WHERE p.id = ?'
        );
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO products
             (category_id, supplier_id, sku, name, description, unit_cost, selling_price,
              reorder_point, reorder_qty, barcode, qr_code_data, track_serial, track_batch)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $data['category_id'], $data['supplier_id'], $data['sku'], $data['name'],
            $data['description'], $data['unit_cost'], $data['selling_price'],
            $data['reorder_point'], $data['reorder_qty'], $data['barcode'],
            $data['qr_code_data'], $data['track_serial'], $data['track_batch'],
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    public function update(int $id, array $data): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE products SET category_id = ?, supplier_id = ?, sku = ?, name = ?,
                description = ?, unit_cost = ?, selling_price = ?, reorder_point = ?,
                reorder_qty = ?, barcode = ?, qr_code_data = ?, track_serial = ?, track_batch = ?
             WHERE id = ? AND is_active = 1'
        );
        $stmt->execute([
            $data['category_id'], $data['supplier_id'], $data['sku'], $data['name'],
            $data['description'], $data['unit_cost'], $data['selling_price'],
            $data['reorder_point'], $data['reorder_qty'], $data['barcode'],
            $data['qr_code_data'], $data['track_serial'], $data['track_batch'], $id,
        ]);
    }
}
