<?php
require __DIR__ . '/../includes/auth_check.php';
require __DIR__ . '/../includes/inventory_helpers.php';
require_role('admin');
require_post();

[$d, $err] = product_input();
if ($err) redirect($err, 'error');

try {
    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO products (sku,name,category,supplier,quantity,reorder_level,unit_price) VALUES (?,?,?,?,?,?,?)')
        ->execute([$d['sku'], $d['name'], $d['category'], $d['supplier'], $d['quantity'], $d['reorder_level'], $d['price']]);
    $id = (int)$pdo->lastInsertId();
    if ($d['quantity'] > 0) {
        record_stock_movement($pdo, $id, (int)$_SESSION['uid'], $d['quantity'], 0, $d['quantity'], 'Initial stock');
    }
    $pdo->commit();
    redirect('Added ' . $d['name'] . '.');
} catch (PDOException $ex) {
    $pdo->rollBack();
    redirect($ex->getCode() === '23000' ? 'That SKU already exists.' : 'Could not add the product.', 'error');
}
