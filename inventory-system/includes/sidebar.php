<aside class="sidebar" id="sidebar" aria-label="Main navigation">
  <?php $isAdmin = ($_SESSION['role'] ?? '') === 'admin'; $home = $isAdmin ? 'admin_dashboard.php' : 'staff_dashboard.php'; ?>
  <a class="brand" href="<?= e($home) ?>"><span class="logo" aria-hidden="true">S</span>Stockroom</a>
  <?php $currentPage = basename($_SERVER['SCRIPT_NAME'] ?? ''); ?>
  <nav>
    <a class="<?= $currentPage === 'stock_activity.php' ? '' : 'active' ?>" href="<?= e($home) ?>"><span aria-hidden="true">▦</span> Dashboard</a>
    <a class="<?= $currentPage === 'stock_activity.php' ? 'active' : '' ?>" href="stock_activity.php"><span aria-hidden="true">↻</span> Stock activity</a>
    <a href="<?= e($home) ?>#inventory"><span aria-hidden="true">▤</span> Inventory</a>
    <?php if ($isAdmin): ?>
      <a href="admin_dashboard.php#add"><span aria-hidden="true">＋</span> Add product</a>
      <a href="admin_dashboard.php#users"><span aria-hidden="true">♙</span> Manage users</a>
    <?php endif; ?>
  </nav>
  <div class="side-foot">
    <p class="side-note"><?= $isAdmin ? 'Manage inventory, users and stock activity.' : 'You can view inventory and record stock movements.' ?></p>
    <form method="post" action="logout.php" class="user-box">
      <?= csrf_field() ?>
      <span class="user-avatar" aria-hidden="true"><?= e(strtoupper(substr($_SESSION['uname'] ?? 'U', 0, 1))) ?></span>
      <span class="user-name"><?= e($_SESSION['uname'] ?? '') ?><small class="user-role"><?= e(ucfirst($_SESSION['role'] ?? '')) ?></small></span>
      <button class="btn small side-signout" type="submit">Sign out</button>
    </form>
  </div>
</aside>
<button class="sidebar-scrim" id="sidebar-scrim" type="button" aria-label="Close navigation"></button>
