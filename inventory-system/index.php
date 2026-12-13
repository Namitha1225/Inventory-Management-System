<?php
define('APP_BOOTSTRAPPED', true);
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/auth_check.php';
require_role('admin');
require __DIR__ . '/includes/dashboard_helpers.php';

$q = trim((string)($_GET['q'] ?? ''));
$cat = trim((string)($_GET['category'] ?? ''));
$status = (string)($_GET['status'] ?? '');
$kpiQuery = $pdo->prepare(
    'SELECT COUNT(*) AS total,
            COALESCE(SUM(quantity * unit_price), 0) AS value,
            COALESCE(SUM(quantity > 0 AND quantity <= reorder_level), 0) AS low,
            COUNT(DISTINCT category) AS categories
     FROM products'
);
$kpiQuery->execute();
$kpi = $kpiQuery->fetch();

$where = [];
$args = [];
if ($cat !== '') {
    $where[] = 'category = ?';
    $args[] = $cat;
}
if ($status === 'in') {
    $where[] = 'quantity > reorder_level';
}
if ($status === 'low') {
    $where[] = 'quantity > 0 AND quantity <= reorder_level';
}
if ($status === 'out') {
    $where[] = 'quantity = 0';
}

$productQuery = $pdo->prepare(
    'SELECT * FROM products' .
    ($where ? ' WHERE ' . implode(' AND ', $where) : '') .
    ' ORDER BY updated_at DESC, id DESC'
);
$productQuery->execute($args);
$products = $productQuery->fetchAll();

$categories = $pdo->query('SELECT DISTINCT category FROM products ORDER BY category')
    ->fetchAll(PDO::FETCH_COLUMN);
$moves = $pdo->query(
    'SELECT m.change_qty, m.reason, m.created_at, p.name, p.sku
     FROM stock_movements m
     JOIN products p ON p.id = m.product_id
     ORDER BY m.created_at DESC, m.id DESC
     LIMIT 8'
)->fetchAll();
$users = $pdo->query('SELECT id, username, email, role, created_at FROM users ORDER BY created_at DESC, id DESC')
    ->fetchAll();

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

require __DIR__ . '/pages/dashboard.php';
