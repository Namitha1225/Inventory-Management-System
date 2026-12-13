<?php

function inventory_filters_from_request(): array
{
    $q = trim((string)($_GET['q'] ?? ''));
    $category = trim((string)($_GET['category'] ?? ''));
    $status = (string)($_GET['status'] ?? '');

    return [
        'q' => function_exists('mb_substr') ? mb_substr($q, 0, 100) : substr($q, 0, 100),
        'category' => function_exists('mb_substr') ? mb_substr($category, 0, 80) : substr($category, 0, 80),
        'status' => in_array($status, ['in', 'low', 'out'], true) ? $status : '',
    ];
}

function inventory_filter_conditions(array $filters): array
{
    $conditions = [];
    $params = [];

    if ($filters['q'] !== '') {
        $term = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['q']);
        $conditions[] = "(name LIKE ? ESCAPE '!' OR sku LIKE ? ESCAPE '!')";
        $params[] = '%' . $term . '%';
        $params[] = '%' . $term . '%';
    }
    if ($filters['category'] !== '') {
        $conditions[] = 'category = ?';
        $params[] = $filters['category'];
    }
    if ($filters['status'] === 'in') {
        $conditions[] = 'quantity > reorder_level';
    } elseif ($filters['status'] === 'low') {
        $conditions[] = 'quantity > 0 AND quantity <= reorder_level';
    } elseif ($filters['status'] === 'out') {
        $conditions[] = 'quantity = 0';
    }

    return [$conditions ? ' WHERE ' . implode(' AND ', $conditions) : '', $params];
}

function fetch_inventory_products(PDO $pdo, array $filters): array
{
    [$where, $params] = inventory_filter_conditions($filters);
    $stmt = $pdo->prepare(
        'SELECT id, sku, name, category, quantity, reorder_level, updated_at
         FROM products' . $where . ' ORDER BY name, id'
    );
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function fetch_inventory_summary(PDO $pdo): array
{
    return $pdo->query(
        'SELECT COUNT(*) AS product_count,
                COALESCE(SUM(quantity), 0) AS total_units,
                COALESCE(SUM(CASE WHEN quantity > reorder_level THEN 1 ELSE 0 END), 0) AS in_stock_count,
                COALESCE(SUM(CASE WHEN quantity > reorder_level THEN quantity ELSE 0 END), 0) AS in_stock_units,
                COALESCE(SUM(CASE WHEN quantity > 0 AND quantity <= reorder_level THEN 1 ELSE 0 END), 0) AS low_stock_count,
                COALESCE(SUM(CASE WHEN quantity = 0 THEN 1 ELSE 0 END), 0) AS out_of_stock_count
         FROM products'
    )->fetch();
}

function record_stock_movement(
    PDO $pdo,
    int $productId,
    ?int $userId,
    int $delta,
    int $quantityBefore,
    int $quantityAfter,
    string $note
): void {
    $note = trim($note);
    if ($note === '') {
        $note = $delta > 0 ? 'Stock in' : 'Stock out';
    }
    $note = function_exists('mb_substr') ? mb_substr($note, 0, 255) : substr($note, 0, 255);
    $reason = $delta > 0 ? 'Stock in' : 'Stock out';

    $stmt = $pdo->prepare(
        'INSERT INTO stock_movements
            (product_id, user_id, change_qty, delta, quantity_before, quantity_after, reason, note)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $productId,
        $userId,
        $delta,
        $delta,
        $quantityBefore,
        $quantityAfter,
        $reason,
        $note,
    ]);
}
