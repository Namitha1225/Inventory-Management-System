<?php
require __DIR__ . '/../includes/auth_check.php';
require __DIR__ . '/../includes/inventory_helpers.php';
require_role('admin');
require_post();

$id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);
[$d, $err] = product_input();
if (!$id) redirect('Invalid product.', 'error');
if ($err) redirect($err, 'error');

try {
    $pdo->beginTransaction();
    $old = $pdo->prepare('SELECT quantity FROM products WHERE id = ? FOR UPDATE');
    $old->execute([$id]);
    $row = $old->fetch();
    if (!$row) { $pdo->rollBack(); redirect('Product not found.', 'error'); }

    $pdo->prepare('UPDATE products SET sku=?, name=?, category=?, supplier=?, quantity=?, reorder_level=?, unit_price=? WHERE id=?')
        ->execute([$d['sku'], $d['name'], $d['category'], $d['supplier'], $d['quantity'], $d['reorder_level'], $d['price'], $id]);

    $diff = $d['quantity'] - (int)$row['quantity'];
    if ($diff !== 0) {
        record_stock_movement(
            $pdo,
            (int)$id,
            (int)$_SESSION['uid'],
            $diff,
            (int)$row['quantity'],
            (int)$d['quantity'],
            'Manual edit'
        );
    }
    $pdo->commit();
    redirect('Saved changes to ' . $d['name'] . '.');
} catch (PDOException $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    redirect($ex->getCode() === '23000' ? 'That SKU already exists.' : 'Could not save changes.', 'error');
}
