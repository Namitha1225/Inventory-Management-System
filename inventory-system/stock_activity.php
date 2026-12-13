<?php
define('APP_BOOTSTRAPPED', true);
require __DIR__ . '/includes/auth_check.php';
require_role('admin', 'staff');
require __DIR__ . '/includes/dashboard_helpers.php';

$productId = filter_var($_GET['product'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$userId = filter_var($_GET['user'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$from = (string)($_GET['from'] ?? '');
$to = (string)($_GET['to'] ?? '');
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$page = $page ?: 1;
$validDate = static function (string $date): bool {
    if (!preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $date)) {
        return false;
    }
    [$year, $month, $day] = array_map('intval', explode('-', $date));
    return checkdate($month, $day, $year);
};
if (!$validDate($from)) {
    $from = '';
}
if (!$validDate($to)) {
    $to = '';
}

$conditions = [];
$params = [];
if ($productId) {
    $conditions[] = 'm.product_id = ?';
    $params[] = $productId;
}
if ($userId) {
    $conditions[] = 'm.user_id = ?';
    $params[] = $userId;
}
if ($from !== '') {
    $conditions[] = 'm.created_at >= ?';
    $params[] = $from . ' 00:00:00';
}
if ($to !== '') {
    $until = (new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d');
    $conditions[] = 'm.created_at < ?';
    $params[] = $until . ' 00:00:00';
}
$where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
$countStmt = $pdo->prepare(
    'SELECT COUNT(*) FROM stock_movements m
     JOIN products p ON p.id = m.product_id
     LEFT JOIN users u ON u.id = m.user_id' . $where
);
$countStmt->execute($params);
$totalMovements = (int)$countStmt->fetchColumn();
$pageSize = 100;
$pageCount = max(1, (int)ceil($totalMovements / $pageSize));
$page = min($page, $pageCount);
$offset = ($page - 1) * $pageSize;
$stmt = $pdo->prepare(
    'SELECT m.id, m.delta, m.quantity_before, m.quantity_after, m.note, m.created_at,
            p.name, p.sku, u.username
     FROM stock_movements m
     JOIN products p ON p.id = m.product_id
     LEFT JOIN users u ON u.id = m.user_id' . $where . '
     ORDER BY m.created_at DESC, m.id DESC
     LIMIT ? OFFSET ?'
);
foreach ($params as $index => $value) {
    $stmt->bindValue($index + 1, $value);
}
$stmt->bindValue(count($params) + 1, $pageSize, PDO::PARAM_INT);
$stmt->bindValue(count($params) + 2, $offset, PDO::PARAM_INT);
$stmt->execute();
$movements = $stmt->fetchAll();
$products = $pdo->query('SELECT id, name, sku FROM products ORDER BY name, sku')->fetchAll();
$users = $pdo->query('SELECT id, username FROM users ORDER BY username')->fetchAll();
$filters = ['product' => $productId ?: '', 'user' => $userId ?: '', 'from' => $from, 'to' => $to];
$filterQuery = http_build_query(array_filter($filters, static fn($value) => $value !== ''));
$pageUrl = static function (int $number) use ($filterQuery): string {
    return 'stock_activity.php?' . ($filterQuery !== '' ? $filterQuery . '&' : '') . 'page=' . $number;
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#060d18">
  <title>Stock activity · Stockroom</title>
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
        <h1>Stock activity</h1>
        <p class="muted">A traceable history of inventory movements.</p>
      </div>
      <div class="profile-badge">
        <span class="user-avatar" aria-hidden="true"><?= e(strtoupper(substr($_SESSION['uname'] ?? 'U', 0, 1))) ?></span>
        <span><strong><?= e($_SESSION['uname'] ?? '') ?></strong><small><?= e(ucfirst($_SESSION['role'])) ?></small></span>
      </div>
    </header>

    <section class="card activity-card">
      <div class="card-head inventory-head activity-head">
        <div>
          <h2>Movement history</h2>
          <p class="muted"><?= number_format($totalMovements) ?> movement<?= $totalMovements === 1 ? '' : 's' ?> found</p>
        </div>
        <form class="filters activity-filters" method="get" action="stock_activity.php">
          <label class="sr-only" for="activity-product">Filter by product</label>
          <select id="activity-product" name="product">
            <option value="">All products</option>
            <?php foreach ($products as $product): ?>
              <option value="<?= (int)$product['id'] ?>" <?= (int)$product['id'] === $productId ? 'selected' : '' ?>><?= e($product['name'] . ' (' . $product['sku'] . ')') ?></option>
            <?php endforeach; ?>
          </select>
          <label class="sr-only" for="activity-user">Filter by user</label>
          <select id="activity-user" name="user">
            <option value="">All users</option>
            <?php foreach ($users as $user): ?>
              <option value="<?= (int)$user['id'] ?>" <?= (int)$user['id'] === $userId ? 'selected' : '' ?>><?= e($user['username']) ?></option>
            <?php endforeach; ?>
          </select>
          <label class="sr-only" for="activity-from">From date</label>
          <input id="activity-from" type="date" name="from" value="<?= e($from) ?>">
          <label class="sr-only" for="activity-to">To date</label>
          <input id="activity-to" type="date" name="to" value="<?= e($to) ?>">
          <button class="btn" type="submit">Filter</button>
          <?php if ($filterQuery !== ''): ?><a class="btn ghost" href="stock_activity.php">Clear</a><?php endif; ?>
        </form>
      </div>
      <div class="table-wrap activity-table">
        <table class="movement-table">
          <thead>
            <tr><th>Product</th><th>Change</th><th class="num">Before</th><th class="num">After</th><th>Note</th><th>User</th><th>Date</th></tr>
          </thead>
          <tbody>
            <?php foreach ($movements as $movement): $delta = (int)$movement['delta']; ?>
              <tr>
                <td><strong><?= e($movement['name']) ?></strong><br><span class="muted"><?= e($movement['sku']) ?></span></td>
                <td><span class="delta <?= $delta >= 0 ? 'plus' : 'minus' ?>"><?= $delta > 0 ? '+' : '' ?><?= number_format($delta) ?></span></td>
                <td class="num"><?= $movement['quantity_before'] === null ? '—' : number_format((int)$movement['quantity_before']) ?></td>
                <td class="num"><?= $movement['quantity_after'] === null ? '—' : number_format((int)$movement['quantity_after']) ?></td>
                <td><?= e($movement['note']) ?></td>
                <td><?= e($movement['username'] ?? 'System / legacy') ?></td>
                <td class="muted" title="<?= e($movement['created_at']) ?>"><?= e(date('M j, Y H:i', strtotime($movement['created_at']))) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        <?php if (!$movements): ?><p class="empty">No stock movements match these filters.</p><?php endif; ?>
      </div>
      <?php if ($pageCount > 1): ?>
        <nav class="pagination" aria-label="Movement history pages">
          <?php if ($page > 1): ?><a class="btn small" href="<?= e($pageUrl($page - 1)) ?>">Previous</a><?php endif; ?>
          <span class="muted">Page <?= $page ?> of <?= $pageCount ?></span>
          <?php if ($page < $pageCount): ?><a class="btn small" href="<?= e($pageUrl($page + 1)) ?>">Next</a><?php endif; ?>
        </nav>
      <?php endif; ?>
    </section>
  </main>
</div>
<script src="assets/js/app.js?v=4" defer></script>
</body>
</html>
