<?php
require __DIR__ . '/../includes/auth_check.php';
require_role('admin');
require_post();

$id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);
if (!$id) redirect('Invalid product.', 'error');

$stmt = $pdo->prepare('DELETE FROM products WHERE id = ?');
$stmt->execute([$id]);
redirect($stmt->rowCount() ? 'Product deleted.' : 'Product not found.', $stmt->rowCount() ? 'success' : 'error');
