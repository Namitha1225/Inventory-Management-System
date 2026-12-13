<?php
$pageTitle = $pageTitle ?? 'Stockroom';
$roleLabels = ['admin' => 'Administrator', 'warehouse_manager' => 'Inventory Manager', 'store_clerk' => 'Staff'];
$currentPath = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
if (str_starts_with($currentPath, $basePath)) {
  $currentPath = substr($currentPath, strlen($basePath)) ?: '/';
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#101a2d">
  <title><?= e($pageTitle) ?> · Stockroom</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="<?= e($basePath) ?>/assets/app.css?v=4">
  <?php if (!empty($useCharts)): ?><script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js" defer></script><?php endif; ?>
</head>
<body>
<?php if ($currentUser): ?>
<div class="app-shell">
  <aside class="sidebar" id="sidebar">
    <a class="brand" href="<?= e($basePath) ?>/"><span class="brand-mark">S</span><span>Stockroom<small>INVENTORY OPERATIONS</small></span></a>
    <nav class="navigation" aria-label="Main navigation">
      <a href="<?= e($basePath) ?>/" class="<?= $currentPath === '/' ? 'active' : '' ?>">▦ <span>Dashboard</span></a>
      <a href="<?= e($basePath) ?>/products" class="<?= str_starts_with($currentPath, '/products') ? 'active' : '' ?>">▤ <span>Inventory</span></a>
      <a href="<?= e($basePath) ?>/activity" class="<?= str_starts_with($currentPath, '/activity') ? 'active' : '' ?>">↕ <span>Stock activity</span></a>
      <a href="<?= e($basePath) ?>/account/password" class="<?= str_starts_with($currentPath, '/account/password') ? 'active' : '' ?>">⚿ <span>Change password</span></a>
      <div class="nav-caption">OPERATIONS</div>
      <?php if (in_array($currentUser['role'], ['admin', 'warehouse_manager'], true)): ?>
      <a href="<?= e($basePath) ?>/receiving" class="<?= str_starts_with($currentPath, '/receiving') ? 'active' : '' ?>">⇩ <span>Receiving</span></a>
      <a href="<?= e($basePath) ?>/transfers" class="<?= str_starts_with($currentPath, '/transfers') ? 'active' : '' ?>">⇄ <span>Transfers</span></a>
      <a href="<?= e($basePath) ?>/reordering" class="<?= str_starts_with($currentPath, '/reordering') ? 'active' : '' ?>">◷ <span>Reordering</span></a>
      <a href="<?= e($basePath) ?>/returns" class="<?= str_starts_with($currentPath, '/returns') ? 'active' : '' ?>">↶ <span>Returns</span></a>
      <?php endif; ?>
      <a href="<?= e($basePath) ?>/orders" class="<?= str_starts_with($currentPath, '/orders') ? 'active' : '' ?>">▣ <span>Sales orders</span></a>
      <?php if (in_array($currentUser['role'], ['admin', 'warehouse_manager'], true)): ?>
      <div class="nav-caption">INSIGHTS</div>
      <a href="<?= e($basePath) ?>/reports" class="<?= str_starts_with($currentPath, '/reports') ? 'active' : '' ?>">⌁ <span>Reports</span></a>
      <?php endif; ?>
      <?php if ($currentUser['role'] === 'admin'): ?>
      <div class="nav-caption">ADMINISTRATION</div>
      <a href="<?= e($basePath) ?>/users" class="<?= str_starts_with($currentPath, '/users') ? 'active' : '' ?>">♙ <span>Users & roles</span></a>
      <a href="<?= e($basePath) ?>/integrations" class="<?= str_starts_with($currentPath, '/integrations') ? 'active' : '' ?>">⌘ <span>Integrations</span></a>
      <?php endif; ?>
    </nav>
    <div class="sidebar-note">Inventory and stock movements are available for your assigned locations.</div>
    <div class="sidebar-profile">
      <div class="avatar"><?= e(strtoupper(substr($currentUser['username'], 0, 1))) ?></div>
      <div class="profile-copy"><strong><?= e($currentUser['username']) ?></strong><small><?= e($roleLabels[$currentUser['role']] ?? $currentUser['role']) ?></small></div>
      <form method="post" action="<?= e($basePath) ?>/logout"><input type="hidden" name="_csrf" value="<?= e(\App\Core\Csrf::token()) ?>"><button class="signout" type="submit" title="Sign out">↗</button></form>
    </div>
  </aside>
  <main class="main-content">
    <header class="mobile-header"><button class="icon-button" id="menuToggle" aria-label="Toggle navigation">☰</button><a class="brand compact" href="<?= e($basePath) ?>/"><span class="brand-mark">S</span>Stockroom</a></header>
    <div class="page-wrap">
      <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>" role="status"><?= e($flash['message']) ?><button class="alert-close" aria-label="Close">×</button></div><?php endif; ?>
      <?= $content ?>
      <footer class="footer">Stockroom <span>·</span> Inventory operations</footer>
    </div>
  </main>
</div>
<?php else: ?>
<main class="auth-shell">
  <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?> auth-alert" role="status"><?= e($flash['message']) ?></div><?php endif; ?>
  <?= $content ?>
</main>
<?php endif; ?>
<script src="<?= e($basePath) ?>/assets/app.js?v=4" defer></script>
</body>
</html>
