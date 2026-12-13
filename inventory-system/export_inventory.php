<?php
require __DIR__ . '/includes/auth_check.php';
require_role('admin', 'staff');
require __DIR__ . '/includes/dashboard_helpers.php';
require __DIR__ . '/includes/inventory_helpers.php';

$filters = inventory_filters_from_request();
$products = fetch_inventory_products($pdo, $filters);

$safeCsvText = static function (string $value): string {
    if (preg_match('/\A[\s]*[=+\-@]/u', $value)) {
        return "'" . $value;
    }
    return $value;
};

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="stockroom-inventory-' . date('Y-m-d') . '.csv"');
header('X-Content-Type-Options: nosniff');
$output = fopen('php://output', 'wb');
if ($output === false) {
    http_response_code(500);
    exit('Could not generate the inventory export.');
}
fwrite($output, "\xEF\xBB\xBF");
fputcsv($output, ['Product', 'SKU', 'Category', 'Quantity', 'Reorder level', 'Status', 'Updated'], ',', '"', '');
foreach ($products as $product) {
    [, $status] = status_of((int)$product['quantity'], (int)$product['reorder_level']);
    fputcsv($output, [
        $safeCsvText((string)$product['name']),
        $safeCsvText((string)$product['sku']),
        $safeCsvText((string)$product['category']),
        (int)$product['quantity'],
        (int)$product['reorder_level'],
        $status,
        date('Y-m-d H:i:s', strtotime($product['updated_at'])),
    ], ',', '"', '');
}
fclose($output);
