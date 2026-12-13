<?php
require __DIR__ . '/../includes/auth_check.php';
require_role('admin', 'staff');
require __DIR__ . '/../includes/dashboard_helpers.php';
require __DIR__ . '/../includes/inventory_helpers.php';

$wantsJson = str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
$respond = static function (int $status, array $body) use ($wantsJson): never {
    if ($wantsJson) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    redirect((string)($body['error'] ?? $body['message'] ?? 'Stock updated.'), $status < 400 ? 'success' : 'error');
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $respond(405, ['error' => 'Use POST to adjust stock.']);
}
if (!isset($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
    $respond(403, ['error' => 'Your session expired. Refresh the page and try again.']);
}

$id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$amount = filter_var($_POST['amount'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]);
$direction = (string)($_POST['direction'] ?? '');
$note = trim((string)($_POST['note'] ?? ''));
if (!$id || !$amount || !in_array($direction, ['in', 'out'], true)) {
    $respond(422, ['error' => 'Choose stock in or out and enter a whole quantity from 1 to 1,000,000.']);
}
if (strlen($note) > 255) {
    $respond(422, ['error' => 'The movement note must be 255 characters or fewer.']);
}

try {
    $pdo->beginTransaction();
    $select = $pdo->prepare(
        'SELECT id, sku, name, category, quantity, reorder_level
         FROM products WHERE id = ? FOR UPDATE'
    );
    $select->execute([$id]);
    $product = $select->fetch();
    if (!$product) {
        $pdo->rollBack();
        $respond(404, ['error' => 'Product not found.']);
    }

    $before = (int)$product['quantity'];
    $delta = $direction === 'in' ? (int)$amount : -(int)$amount;
    $after = $before + $delta;
    if ($after < 0) {
        $pdo->rollBack();
        $respond(422, ['error' => 'Only ' . number_format($before) . ' units are available.']);
    }
    if ($after > 4294967295) {
        $pdo->rollBack();
        $respond(422, ['error' => 'The resulting stock quantity is too large.']);
    }

    $update = $pdo->prepare('UPDATE products SET quantity = ? WHERE id = ?');
    $update->execute([$after, $id]);
    record_stock_movement($pdo, (int)$id, (int)$_SESSION['uid'], $delta, $before, $after, $note);
    $pdo->commit();

    $refresh = $pdo->prepare(
        'SELECT id, sku, name, category, quantity, reorder_level, updated_at
         FROM products WHERE id = ?'
    );
    $refresh->execute([$id]);
    $updatedProduct = $refresh->fetch();
    [$statusClass, $statusLabel] = status_of((int)$updatedProduct['quantity'], (int)$updatedProduct['reorder_level']);
    $summary = fetch_inventory_summary($pdo);
    foreach ($summary as $key => $value) {
        $summary[$key] = (int)$value;
    }

    $respond(200, [
        'message' => ($delta > 0 ? 'Added ' : 'Removed ') . number_format(abs($delta)) . ' × ' . $updatedProduct['name'] . '.',
        'product' => [
            'id' => (int)$updatedProduct['id'],
            'quantity' => (int)$updatedProduct['quantity'],
            'reorder_level' => (int)$updatedProduct['reorder_level'],
            'updated_at' => $updatedProduct['updated_at'],
            'updated_label' => date('M j, Y', strtotime($updatedProduct['updated_at'])),
            'status_class' => $statusClass,
            'status_label' => $statusLabel,
        ],
        'summary' => $summary,
    ]);
} catch (PDOException $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($ex->getMessage());
    $respond(500, ['error' => 'Could not update stock. Please try again.']);
}
