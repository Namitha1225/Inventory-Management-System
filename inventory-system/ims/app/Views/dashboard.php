<?php
$pageTitle = 'Dashboard';
$useCharts = true;
?>
<header class="page-heading">
  <div><span class="eyebrow">OVERVIEW</span><h1>Good day, <?= e($currentUser['username']) ?></h1><p>Here’s what’s happening across your inventory.</p></div>
  <form method="get" class="inline-filter"><label for="location">Location</label><select name="location" id="location" onchange="this.form.submit()"><?php foreach ($locations as $location): ?><option value="<?= (int)$location['id'] ?>" <?= $locationId === (int)$location['id'] ? 'selected' : '' ?>><?= e($location['name']) ?></option><?php endforeach; ?></select></form>
</header>
<section class="metric-grid">
  <?php if ($currentUser['role'] === 'store_clerk'): ?><article class="metric-card"><span class="metric-label">Total units</span><strong><?= e(number_format((float)$metrics['total_on_hand'])) ?></strong><small>On hand at this location</small><span class="metric-icon blue">▤</span></article><?php else: ?><article class="metric-card"><span class="metric-label">Inventory valuation</span><strong><?= e(money_inr($metrics['inventory_value'])) ?></strong><small>Available stock at cost</small><span class="metric-icon blue">▤</span></article><?php endif; ?>
  <article class="metric-card"><span class="metric-label">Active products</span><strong><?= (int)$metrics['total_products'] ?></strong><small>Products in the catalog</small><span class="metric-icon violet">▤</span></article>
  <article class="metric-card"><span class="metric-label">Active categories</span><strong><?= (int)$metrics['active_categories'] ?></strong><small>Categories with products</small><span class="metric-icon blue">⌘</span></article>
  <article class="metric-card"><span class="metric-label">Low-stock items</span><strong><?= (int)$metrics['low_stock_count'] ?></strong><small>At or below reorder point</small><span class="metric-icon amber">!</span></article>
  <article class="metric-card"><span class="metric-label">Pending orders</span><strong><?= (int)$metrics['pending_orders'] ?></strong><small>Awaiting fulfillment</small><span class="metric-icon violet">▣</span></article>
  <article class="metric-card"><span class="metric-label">Expiring soon</span><strong><?= (int)$metrics['expiring_batches'] ?></strong><small>Within the next 30 days</small><span class="metric-icon red">◷</span></article>
</section>
<section class="dashboard-grid">
  <article class="panel chart-panel"><div class="panel-heading"><div><h2>Revenue vs. cost of goods</h2><p>Monthly shipped orders · last 12 months</p></div><span class="period-tag">12 months</span></div><div class="chart-holder"><canvas id="revenueChart" aria-label="Revenue compared with cost of goods sold"></canvas></div></article>
  <article class="panel"><div class="panel-heading"><div><h2>Low-stock watch</h2><p>Items that may need replenishment</p></div><a class="text-link" href="<?= e($basePath) ?>/reordering">View all →</a></div>
    <?php if (!$lowStock): ?><div class="empty-state">All clear — no low-stock items at this location.</div><?php else: ?><div class="compact-list"><?php foreach (array_slice($lowStock, 0, 6) as $item): ?><div class="compact-row"><div><strong><?= e($item['name']) ?></strong><small><?= e($item['sku']) ?> · <?= e($item['location']) ?></small></div><span class="stock-value"><?= (int)$item['on_hand'] - (int)$item['reserved'] ?> <small>/ <?= (int)$item['threshold_value'] ?></small></span></div><?php endforeach; ?></div><?php endif; ?>
  </article>
</section>
<section class="dashboard-grid">
  <article class="panel"><div class="panel-heading"><div><h2>Recent stock activity</h2><p>Latest movements at this location</p></div><a class="text-link" href="<?= e($basePath) ?>/activity">All activity →</a></div>
    <?php if (!$activity): ?><div class="empty-state">No stock movements have been recorded yet.</div><?php else: ?><div class="table-wrap"><table><thead><tr><th>PRODUCT</th><th>MOVEMENT</th><th>CHANGE</th><th>WHEN</th></tr></thead><tbody><?php foreach ($activity as $row): ?><tr><td><strong><?= e($row['product']) ?></strong><small class="subline"><?= e($row['sku']) ?></small></td><td><span class="badge badge-neutral"><?= e(str_replace('_', ' ', $row['type'])) ?></span></td><td class="<?= (int)$row['quantity_change'] < 0 ? 'negative' : 'positive' ?>"><?= (int)$row['quantity_change'] > 0 ? '+' : '' ?><?= (int)$row['quantity_change'] ?></td><td><?= e(date('M j, Y', strtotime($row['created_at']))) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
  </article>
  <article class="panel"><div class="panel-heading"><div><h2>Expiring batches</h2><p>Review items expiring in 30 days</p></div></div>
    <?php if (!$expiring): ?><div class="empty-state">No batches expiring soon.</div><?php else: ?><div class="compact-list"><?php foreach (array_slice($expiring, 0, 6) as $batch): ?><div class="compact-row"><div><strong><?= e($batch['name']) ?></strong><small><?= e($batch['batch_number']) ?> · <?= (int)$batch['quantity_on_hand'] ?> units</small></div><span class="date-chip"><?= e(date('M j', strtotime($batch['expiry_date']))) ?></span></div><?php endforeach; ?></div><?php endif; ?>
  </article>
</section>
<script type="application/json" id="revenue-data"><?= json_encode($revenue, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
