<?php
if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#0f172a">
  <title>Inventory overview · Stockroom</title>
  <link rel="stylesheet" href="assets/css/style.css?v=4">
</head>
<body>
<div class="app">
  <?php require __DIR__ . '/../includes/sidebar.php'; ?>

  <main class="main">
    <header class="topbar">
      <button class="menu-toggle" id="menu-toggle" type="button" aria-label="Open navigation" aria-expanded="false" aria-controls="sidebar">
        <span></span><span></span><span></span>
      </button>
      <div class="page-heading">
        <h1>Inventory overview</h1>
        <p class="muted">A clear view of your products, stock and activity.</p>
      </div>
      <form class="global-search" method="get" action="admin_dashboard.php" role="search">
        <span aria-hidden="true">⌕</span>
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search products, SKU or supplier" aria-label="Search products">
        <?php if ($cat !== ''): ?><input type="hidden" name="category" value="<?= e($cat) ?>"><?php endif; ?>
        <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
      </form>
      <div class="profile-badge">
        <span class="user-avatar" aria-hidden="true"><?= e(strtoupper(substr($_SESSION['uname'] ?? 'U', 0, 1))) ?></span>
        <span><strong><?= e($_SESSION['uname'] ?? '') ?></strong><small>Administrator</small></span>
      </div>
      <a class="btn primary add-cta" href="#add">+ Add product</a>
    </header>

    <?php if ($flash): ?>
      <div class="flash <?= e($flash['type']) ?>" role="status"><?= e($flash['msg']) ?></div>
    <?php endif; ?>

    <section class="kpis" aria-label="Inventory summary">
      <article class="card kpi">
        <span class="kpi-icon indigo" aria-hidden="true">▤</span>
        <span class="muted">Total products</span>
        <strong><?= number_format((int)$kpi['total']) ?></strong>
        <small>Active items in your catalog</small>
      </article>
      <article class="card kpi">
        <span class="kpi-icon blue" aria-hidden="true">$</span>
        <span class="muted">Total stock value</span>
        <strong><?= e(money((float)$kpi['value'])) ?></strong>
        <small>Based on current quantity × unit price</small>
      </article>
      <article class="card kpi warn">
        <span class="kpi-icon amber" aria-hidden="true">!</span>
        <span class="muted">Low stock alerts</span>
        <strong><?= number_format((int)$kpi['low']) ?></strong>
        <small>At or below reorder level</small>
      </article>
      <article class="card kpi">
        <span class="kpi-icon green" aria-hidden="true">◫</span>
        <span class="muted">Categories</span>
        <strong><?= number_format((int)$kpi['categories']) ?></strong>
        <small>Product categories in use</small>
      </article>
    </section>

    <section class="card activity-card" id="recent">
      <div class="card-head">
        <div>
          <h2>Recent stock activity</h2>
          <p class="muted">The latest incoming and outgoing stock changes.</p>
        </div>
        <a class="text-link" href="#inventory">View inventory <span aria-hidden="true">→</span></a>
      </div>
      <?php if (!$moves): ?>
        <p class="empty">No stock activity yet. Adjust a product's stock to see it here.</p>
      <?php else: ?>
        <div class="table-wrap activity-table">
          <table>
            <thead>
              <tr><th>Product</th><th>Movement</th><th>Reason</th><th>Date</th></tr>
            </thead>
            <tbody>
              <?php foreach ($moves as $movement): $change = (int)$movement['change_qty']; ?>
                <tr>
                  <td><strong><?= e($movement['name']) ?></strong><br><span class="muted"><?= e($movement['sku']) ?></span></td>
                  <td><span class="delta <?= $change > 0 ? 'plus' : 'minus' ?>"><?= $change > 0 ? '+' : '−' ?><?= number_format(abs($change)) ?> units</span></td>
                  <td><?= e($movement['reason']) ?></td>
                  <td class="muted" title="<?= e($movement['created_at']) ?>"><?= e(ago($movement['created_at'])) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>

    <section class="card inventory-card" id="inventory">
      <div class="card-head inventory-head">
        <div>
          <h2>All products <span class="muted" id="product-count">(<?= count($products) ?>)</span></h2>
          <p class="muted">Search, filter and make quick stock adjustments.</p>
        </div>
        <form class="filters" method="get" action="admin_dashboard.php">
          <label class="sr-only" for="category-filter">Filter by category</label>
          <select id="category-filter" name="category" aria-label="Filter by category">
            <option value="">All categories</option>
            <?php foreach ($categories as $category): ?>
              <option value="<?= e($category) ?>" <?= $category === $cat ? 'selected' : '' ?>><?= e($category) ?></option>
            <?php endforeach; ?>
          </select>
          <label class="sr-only" for="status-filter">Filter by stock status</label>
          <select id="status-filter" name="status" aria-label="Filter by stock status">
            <option value="">Any status</option>
            <option value="in" <?= $status === 'in' ? 'selected' : '' ?>>In stock</option>
            <option value="low" <?= $status === 'low' ? 'selected' : '' ?>>Low stock</option>
            <option value="out" <?= $status === 'out' ? 'selected' : '' ?>>Out of stock</option>
          </select>
          <?php if ($q !== ''): ?><input type="hidden" name="q" value="<?= e($q) ?>"><?php endif; ?>
          <button class="btn" type="submit">Apply filters</button>
          <?php if ($q !== '' || $cat !== '' || $status !== ''): ?><a class="btn ghost" href="admin_dashboard.php#inventory">Clear</a><?php endif; ?>
        </form>
      </div>

      <div class="table-wrap">
        <table class="product-table">
          <thead>
            <tr>
              <th>Product</th><th>Category</th><th>Supplier</th><th class="num">Quantity</th>
              <th class="num">Unit price</th><th>Status</th><th>Updated</th><th>Adjust stock</th><th>Actions</th>
            </tr>
          </thead>
          <tbody id="product-rows">
            <?php foreach ($products as $product): [$class, $label] = status_of((int)$product['quantity'], (int)$product['reorder_level']); ?>
              <tr data-product-search="<?= e($product['name'] . ' ' . $product['sku'] . ' ' . $product['supplier']) ?>">
                <td><strong><?= e($product['name']) ?></strong><br><span class="muted"><?= e($product['sku']) ?></span></td>
                <td><?= e($product['category']) ?></td>
                <td><?= e($product['supplier']) ?></td>
                <td class="num"><strong><?= number_format((int)$product['quantity']) ?></strong><br><span class="muted">Reorder at <?= number_format((int)$product['reorder_level']) ?></span></td>
                <td class="num"><?= e(money((float)$product['unit_price'])) ?></td>
                <td><span class="badge <?= e($class) ?>"><?= e($label) ?></span></td>
                <td class="muted"><?= e(date('M j, Y', strtotime($product['updated_at']))) ?></td>
                <td>
                  <form class="adjust" method="post" action="actions/update_stock.php">
                    <?= csrf_field() ?><?= back_field() ?>
                    <input type="hidden" name="id" value="<?= (int)$product['id'] ?>">
                    <button class="icon" name="direction" value="out" title="Stock out" aria-label="Remove stock from <?= e($product['name']) ?>">−</button>
                    <input type="number" name="amount" value="1" min="1" max="1000000" aria-label="Quantity to adjust">
                    <button class="icon" name="direction" value="in" title="Stock in" aria-label="Add stock to <?= e($product['name']) ?>">+</button>
                  </form>
                </td>
                <td class="actions">
                  <a class="btn small" href="#edit-<?= (int)$product['id'] ?>">Edit</a>
                  <a class="btn small danger-ghost" href="#delete-<?= (int)$product['id'] ?>">Delete</a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        <?php if (!$products): ?>
          <p class="empty">No products match these filters. Clear them or add a new product.</p>
        <?php endif; ?>
        <p class="empty search-empty" id="search-empty" hidden>No products match your search.</p>
      </div>
    </section>
  </main>
</div>

<datalist id="cats"><?php foreach ($categories as $category): ?><option value="<?= e($category) ?>"><?php endforeach; ?></datalist>

<div class="modal" id="add">
  <a class="backdrop" href="#!" aria-label="Close dialog"></a>
  <form class="dialog" method="post" action="actions/add_product.php">
    <h3>Add product</h3>
    <?= csrf_field() ?><?= back_field() ?>
    <?php product_fields(); ?>
    <div class="dialog-foot"><a class="btn" href="#!">Cancel</a><button class="btn primary" type="submit">Add product</button></div>
  </form>
</div>

<?php foreach ($products as $product): ?>
  <div class="modal" id="edit-<?= (int)$product['id'] ?>">
    <a class="backdrop" href="#!" aria-label="Close dialog"></a>
    <form class="dialog" method="post" action="actions/edit_product.php">
      <h3>Edit product</h3>
      <?= csrf_field() ?><?= back_field() ?>
      <input type="hidden" name="id" value="<?= (int)$product['id'] ?>">
      <?php product_fields($product); ?>
      <div class="dialog-foot"><a class="btn" href="#!">Cancel</a><button class="btn primary" type="submit">Save changes</button></div>
    </form>
  </div>
  <div class="modal" id="delete-<?= (int)$product['id'] ?>">
    <a class="backdrop" href="#!" aria-label="Close dialog"></a>
    <form class="dialog" method="post" action="actions/delete_product.php">
      <h3>Delete <?= e($product['name']) ?>?</h3>
      <p class="muted">This removes the product and its stock history. This action can't be undone.</p>
      <?= csrf_field() ?><?= back_field() ?>
      <input type="hidden" name="id" value="<?= (int)$product['id'] ?>">
      <div class="dialog-foot"><a class="btn" href="#!">Keep product</a><button class="btn danger" type="submit">Delete product</button></div>
    </form>
  </div>
<?php endforeach; ?>

<div class="modal" id="create-user">
  <a class="backdrop" href="#!" aria-label="Close dialog"></a>
  <form class="dialog" method="post" action="actions/create_user.php">
    <h3>Create account</h3>
    <p class="muted">Assign a role for this account. Public sign-ups are always staff.</p>
    <?= csrf_field() ?><?= back_field() ?>
    <label>Username
      <input name="username" autocomplete="username" minlength="3" maxlength="60" pattern="[A-Za-z0-9._-]{3,60}" required>
    </label>
    <label>Email
      <input type="email" name="email" autocomplete="email" maxlength="254" required>
    </label>
    <label>Role
      <select name="role" required><option value="staff">Staff</option><option value="admin">Admin</option></select>
    </label>
    <label>Password
      <span class="password-field">
        <input id="new-user-password" type="password" name="password" autocomplete="new-password" minlength="10" maxlength="72" required>
        <button class="btn small password-toggle" type="button" data-password-toggle="new-user-password" aria-controls="new-user-password" aria-pressed="false">Show</button>
      </span>
    </label>
    <label>Confirm password
      <span class="password-field">
        <input id="new-user-confirm-password" type="password" name="confirm_password" autocomplete="new-password" minlength="10" maxlength="72" required>
        <button class="btn small password-toggle" type="button" data-password-toggle="new-user-confirm-password" aria-controls="new-user-confirm-password" aria-pressed="false">Show</button>
      </span>
    </label>
    <div class="dialog-foot"><a class="btn" href="#!">Cancel</a><button class="btn primary" type="submit">Create user</button></div>
  </form>
</div>

<section class="card user-management" id="users">
  <div class="card-head">
    <div><h2>Manage users</h2><p class="muted">Accounts and access roles.</p></div>
    <a class="btn primary" href="#create-user">+ Create account</a>
  </div>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Username</th><th>Email</th><th>Role</th><th>Created</th><th>Manage</th></tr></thead>
      <tbody>
        <?php foreach ($users as $user): ?>
          <tr>
            <td><strong><?= e($user['username']) ?></strong></td>
            <td><?= e($user['email']) ?></td>
            <td><span class="badge <?= $user['role'] === 'admin' ? 'in' : 'low' ?>"><?= e(ucfirst($user['role'])) ?></span></td>
            <td class="muted"><?= e(date('M j, Y', strtotime($user['created_at']))) ?></td>
            <td>
              <?php if ((int)$user['id'] !== (int)$_SESSION['uid']): ?>
                <form class="adjust" method="post" action="actions/update_user_role.php">
                  <?= csrf_field() ?><?= back_field() ?>
                  <input type="hidden" name="id" value="<?= (int)$user['id'] ?>">
                  <label class="sr-only" for="user-role-<?= (int)$user['id'] ?>">Role for <?= e($user['username']) ?></label>
                  <select id="user-role-<?= (int)$user['id'] ?>" name="role" aria-label="Role for <?= e($user['username']) ?>">
                    <option value="staff" <?= $user['role'] === 'staff' ? 'selected' : '' ?>>Staff</option>
                    <option value="admin" <?= $user['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                  </select>
                  <button class="btn small" type="submit">Update</button>
                </form>
              <?php else: ?>
                <span class="muted">Current account</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<script src="assets/js/app.js?v=4" defer></script>
</body>
</html>
