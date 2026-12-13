<?php
function status_of(int $quantity, int $reorderLevel): array
{
    if ($quantity === 0) {
        return ['out', 'Out of stock'];
    }
    if ($quantity <= $reorderLevel) {
        return ['low', 'Low stock'];
    }
    return ['in', 'In stock'];
}

function ago(string $timestamp): string
{
    $seconds = max(0, time() - strtotime($timestamp));
    if ($seconds < 3600) {
        return max(1, intdiv($seconds, 60)) . ' min ago';
    }
    if ($seconds < 86400) {
        return intdiv($seconds, 3600) . ' h ago';
    }
    return intdiv($seconds, 86400) . ' d ago';
}

function product_fields(?array $product = null): void
{
    ?>
    <div class="grid-2">
      <label>SKU
        <input name="sku" required maxlength="40" value="<?= e($product['sku'] ?? '') ?>">
      </label>
      <label>Category
        <input name="category" required maxlength="80" list="cats" value="<?= e($product['category'] ?? '') ?>">
      </label>
    </div>
    <label>Product name
      <input name="name" required maxlength="150" value="<?= e($product['name'] ?? '') ?>">
    </label>
    <label>Supplier
      <input name="supplier" required maxlength="120" value="<?= e($product['supplier'] ?? '') ?>">
    </label>
    <div class="grid-2">
      <label>Quantity
        <input type="number" name="quantity" min="0" step="1" required value="<?= e($product['quantity'] ?? 0) ?>">
      </label>
      <label>Reorder level
        <input type="number" name="reorder_level" min="0" step="1" required value="<?= e($product['reorder_level'] ?? LOW_STOCK_LIMIT) ?>">
      </label>
    </div>
    <label>Unit price (<?= e(CURRENCY_SYMBOL) ?>)
      <input type="number" name="unit_price" min="0" step="0.01" required value="<?= e($product['unit_price'] ?? '') ?>">
    </label>
    <?php
}
