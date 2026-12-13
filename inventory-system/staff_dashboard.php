<?php
define('APP_BOOTSTRAPPED', true);
require __DIR__ . '/includes/auth_check.php';
require_role('staff');
require __DIR__ . '/includes/dashboard_helpers.php';
require __DIR__ . '/includes/inventory_helpers.php';

$filters = inventory_filters_from_request();
$products = fetch_inventory_products($pdo, $filters);
$summary = fetch_inventory_summary($pdo);
$categories = $pdo->query('SELECT DISTINCT category FROM products ORDER BY category')->fetchAll(PDO::FETCH_COLUMN);
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$statusUrl = static function (string $status) use ($filters): string {
    $query = $filters;
    $query['status'] = $status;
    return 'staff_dashboard.php?' . http_build_query(array_filter($query, static fn($value) => $value !== '')) . '#inventory';
};
$queryString = http_build_query(array_filter($filters, static fn($value) => $value !== ''));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#060d18">
  <title>Staff dashboard · Stockroom</title>
  <link rel="stylesheet" href="assets/css/style.css?v=4">
</head>
<body>
<div class="app">
  <?php require __DIR__ . '/includes/sidebar.php'; ?>
  <main class="main">
    <header class="topbar">
      <button class="menu-toggle" id="menu-toggle" type="button" aria-label="Open navigation" aria-expanded="false" aria-controls="sidebar">
        <span></span><span></span><span></span>
      </button>
      <div class="page-heading">
        <h1>Staff dashboard</h1>
        <p class="muted">View inventory and record stock movements.</p>
      </div>
      <div class="profile-badge">
        <span class="user-avatar" aria-hidden="true"><?= e(strtoupper(substr($_SESSION['uname'] ?? 'U', 0, 1))) ?></span>
        <span><strong><?= e($_SESSION['uname'] ?? '') ?></strong><small>Staff</small></span>
      </div>
    </header>

    <?php if ($flash): ?>
      <div class="flash <?= e($flash['type']) ?>" role="<?= $flash['type'] === 'error' ? 'alert' : 'status' ?>"><?= e($flash['msg']) ?></div>
    <?php endif; ?>
    <div id="stock-feedback" class="flash" role="status" hidden></div>

    <section class="kpis staff-kpis" aria-label="Stock summary">
      <a class="card kpi stock-kpi" href="<?= e($statusUrl('')) ?>" aria-label="Show all inventory">
        <span class="kpi-icon indigo" aria-hidden="true">▤</span>
        <span class="muted">Total stocks</span>
        <strong data-summary="total_units"><?= number_format((int)$summary['total_units']) ?> <small>items</small></strong>
        <small><span data-summary="product_count"><?= number_format((int)$summary['product_count']) ?></span> products</small>
      </a>
      <a class="card kpi stock-kpi" href="<?= e($statusUrl('in')) ?>" aria-label="Filter in-stock products">
        <span class="kpi-icon green" aria-hidden="true">✓</span>
        <span class="muted">In stock</span>
        <strong data-summary="in_stock_count"><?= number_format((int)$summary['in_stock_count']) ?></strong>
        <small><span data-summary="in_stock_units"><?= number_format((int)$summary['in_stock_units']) ?></span> available units</small>
      </a>
      <a class="card kpi stock-kpi warn" href="<?= e($statusUrl('low')) ?>" aria-label="Filter low-stock products">
        <span class="kpi-icon amber" aria-hidden="true">!</span>
        <span class="muted">Low stock</span>
        <strong data-summary="low_stock_count"><?= number_format((int)$summary['low_stock_count']) ?></strong>
        <small>Requires attention</small>
      </a>
      <a class="card kpi stock-kpi urgent" href="<?= e($statusUrl('out')) ?>" aria-label="Filter out-of-stock products">
        <span class="kpi-icon red" aria-hidden="true">×</span>
        <span class="muted">Out of stock</span>
        <strong data-summary="out_of_stock_count"><?= number_format((int)$summary['out_of_stock_count']) ?></strong>
        <small>Immediate reorder needed</small>
      </a>
    </section>

    <section class="card inventory-card" id="inventory">
      <div class="card-head inventory-head staff-inventory-head">
        <div>
          <h2>Inventory <span class="muted" id="product-count">(<?= count($products) ?>)</span></h2>
          <p class="muted">Search products and record stock movements.</p>
        </div>
        <div class="staff-toolbar">
          <form class="filters staff-filters" method="get" action="staff_dashboard.php#inventory">
            <label class="sr-only" for="staff-search">Search products by name or SKU</label>
            <input id="staff-search" type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Search name or SKU">
            <label class="sr-only" for="staff-category">Filter by category</label>
            <select id="staff-category" name="category">
              <option value="">All categories</option>
              <?php foreach ($categories as $category): ?>
                <option value="<?= e($category) ?>" <?= $category === $filters['category'] ? 'selected' : '' ?>><?= e($category) ?></option>
              <?php endforeach; ?>
            </select>
            <label class="sr-only" for="staff-status">Filter by stock status</label>
            <select id="staff-status" name="status">
              <option value="">All statuses</option>
              <option value="in" <?= $filters['status'] === 'in' ? 'selected' : '' ?>>In stock</option>
              <option value="low" <?= $filters['status'] === 'low' ? 'selected' : '' ?>>Low stock</option>
              <option value="out" <?= $filters['status'] === 'out' ? 'selected' : '' ?>>Out of stock</option>
            </select>
            <button class="btn" type="submit">Apply</button>
          </form>
          <div class="toolbar-actions">
            <a class="btn" href="export_inventory.php<?= $queryString !== '' ? '?' . e($queryString) : '' ?>">Export CSV</a>
            <a class="btn ghost" href="staff_dashboard.php<?= $queryString !== '' ? '?' . e($queryString) : '' ?>#inventory">Refresh</a>
          </div>
        </div>
      </div>

      <div class="table-wrap">
        <table class="product-table staff-product-table">
          <thead>
            <tr><th>Product</th><th>Category</th><th class="num">Quantity</th><th>Status</th><th>Updated</th><th>Adjust stock</th></tr>
          </thead>
          <tbody id="staff-product-rows">
            <?php foreach ($products as $product): [$class, $label] = status_of((int)$product['quantity'], (int)$product['reorder_level']); ?>
              <tr data-product-id="<?= (int)$product['id'] ?>">
                <td><strong><?= e($product['name']) ?></strong><br><span class="muted"><?= e($product['sku']) ?></span></td>
                <td><?= e($product['category']) ?></td>
                <td class="num"><strong data-quantity><?= number_format((int)$product['quantity']) ?></strong><br><span class="muted">Reorder at <?= number_format((int)$product['reorder_level']) ?></span></td>
                <td><span class="badge <?= e($class) ?>" data-status><?= e($label) ?></span></td>
                <td class="muted" data-updated title="<?= e($product['updated_at']) ?>"><?= e(date('M j, Y', strtotime($product['updated_at']))) ?></td>
                <td>
                  <form class="adjust stock-adjust-form" method="post" action="actions/adjust_stock.php">
                    <?= csrf_field() ?><?= back_field() ?>
                    <input type="hidden" name="id" value="<?= (int)$product['id'] ?>">
                    <button class="icon" name="direction" value="out" title="Stock out" aria-label="Remove stock from <?= e($product['name']) ?>">−</button>
                    <input type="number" name="amount" value="1" min="1" max="1000000" step="1" required aria-label="Quantity to adjust for <?= e($product['name']) ?>">
                    <button class="icon" name="direction" value="in" title="Stock in" aria-label="Add stock to <?= e($product['name']) ?>">+</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        <?php if (!$products): ?><p class="empty">No products match these filters.</p><?php endif; ?>
      </div>
    </section>
  </main>
</div>
<script src="assets/js/app.js?v=4" defer></script>
</body>
</html>
