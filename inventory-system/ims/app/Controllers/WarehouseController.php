<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Services\StockService;
use App\Services\WebhookDispatcher;
use PDOException;
use RuntimeException;
use Throwable;

final class WarehouseController extends Controller
{
    public function receiving(): void
    {
        $user = Auth::requireRole(['admin', 'warehouse_manager'], $this->basePath);
        $locationIds = Auth::locationIds($this->pdo);
        if (!$locationIds) {
            $this->render('receiving', ['orders' => [], 'csrf' => Csrf::token()]);
            return;
        }
        $ordersStmt = $this->pdo->prepare(
            "SELECT po.id, po.po_number, po.status, po.created_at, s.name AS supplier, l.name AS location,
                    poi.id AS item_id, p.sku, p.name AS product,
                    p.barcode, poi.quantity_ordered, poi.quantity_received, p.track_serial
             FROM purchase_orders po
             JOIN suppliers s ON s.id = po.supplier_id
             JOIN locations l ON l.id = po.location_id
             LEFT JOIN purchase_order_items poi ON poi.purchase_order_id = po.id
             LEFT JOIN products p ON p.id = poi.product_id
             WHERE po.status <> 'Cancelled'
               AND po.location_id IN (" . implode(',', array_fill(0, count($locationIds), '?')) . ")
             ORDER BY po.created_at DESC, po.id DESC"
        );
        $ordersStmt->execute($locationIds);
        $orders = $ordersStmt->fetchAll();
        $this->render('receiving', ['orders' => $orders, 'csrf' => Csrf::token()]);
    }

    public function receive(): void
    {
        $user = Auth::requireRole(['admin', 'warehouse_manager'], $this->basePath);
        $this->post();
        $itemId = filter_var($_POST['item_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $quantity = filter_var($_POST['quantity'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]);
        try {
            if (!$itemId || !$quantity) {
                throw new RuntimeException('Enter a received quantity.');
            }
            $access = $this->pdo->prepare(
                'SELECT po.location_id FROM purchase_order_items poi
                 JOIN purchase_orders po ON po.id = poi.purchase_order_id WHERE poi.id = ?'
            );
            $access->execute([(int)$itemId]);
            if (!in_array((int)$access->fetchColumn(), Auth::locationIds($this->pdo), true)) {
                throw new RuntimeException('Location access denied.');
            }
            (new StockService($this->pdo))->receivePurchaseOrderItem(
                (int)$itemId,
                (int)$quantity,
                trim((string)($_POST['batch_number'] ?? '')),
                trim((string)($_POST['expiry_date'] ?? '')) ?: null,
                (int)$user['id'],
                trim((string)($_POST['serial_number'] ?? '')) ?: null,
                trim((string)($_POST['scan_code'] ?? '')),
                trim((string)($_POST['lot_number'] ?? '')) ?: null
            );
            $itemQuery = $this->pdo->prepare(
                'SELECT poi.product_id, po.location_id FROM purchase_order_items poi
                 JOIN purchase_orders po ON po.id = poi.purchase_order_id WHERE poi.id = ?'
            );
            $itemQuery->execute([(int)$itemId]);
            $stock = $itemQuery->fetch();
            if ($stock) {
                $this->notifyLowStock((int)$stock['product_id'], (int)$stock['location_id']);
            }
            $this->flash('Purchase order receipt recorded.', 'success');
        } catch (Throwable $exception) {
            $this->actionError($exception, 'Could not receive this purchase order item.');
        }
        $this->redirect('/receiving');
    }

    public function placePurchaseOrder(string $id): void
    {
        Auth::requireRole(['admin', 'warehouse_manager'], $this->basePath);
        $this->post();
        $locations = Auth::locationIds($this->pdo);
        $stmt = $this->pdo->prepare(
            "UPDATE purchase_orders SET status = 'Ordered'
             WHERE id = ? AND status = 'Draft'
               AND location_id IN (" . implode(',', array_fill(0, max(1, count($locations)), '?')) . ")"
        );
        $stmt->execute([(int)$id, ...($locations ?: [-1])]);
        $this->flash($stmt->rowCount() ? 'Purchase order placed.' : 'Draft purchase order not found.', $stmt->rowCount() ? 'success' : 'danger');
        $this->redirect('/receiving');
    }

    public function orders(): void
    {
        $user = Auth::requireUser($this->basePath);
        $ids = Auth::locationIds($this->pdo);
        $stmt = $this->pdo->prepare(
            'SELECT so.*, l.name AS location
             FROM sales_orders so JOIN locations l ON l.id = so.location_id
             WHERE so.location_id IN (' . implode(',', array_fill(0, max(1, count($ids)), '?')) . ')
             ORDER BY so.created_at DESC LIMIT 100'
        );
        $stmt->execute($ids ?: [-1]);
        $orders = $stmt->fetchAll();
        $locations = $this->locationsForUser((int)$user['id']);
        $products = $this->pdo->query('SELECT id, sku, name, barcode FROM products WHERE is_active = 1 ORDER BY name')->fetchAll();
        $this->render('orders', ['orders' => $orders, 'locations' => $locations, 'products' => $products, 'csrf' => Csrf::token()]);
    }

    public function createOrder(): void
    {
        $user = Auth::requireRole(['admin', 'warehouse_manager', 'store_clerk'], $this->basePath);
        $this->post();
        try {
            $locationId = filter_var($_POST['location_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$locationId || !in_array((int)$locationId, Auth::locationIds($this->pdo), true)) {
                throw new RuntimeException('Choose an assigned location.');
            }
            $items = $this->submittedItems();
            if (!$items) {
                throw new RuntimeException('Add at least one product to the sales order.');
            }
            $this->pdo->beginTransaction();
            $number = $this->reference('SO');
            $this->pdo->prepare(
                'INSERT INTO sales_orders (order_number, location_id, sales_channel, customer_name, created_by)
                 VALUES (?, ?, ?, ?, ?)'
            )->execute([
                $number,
                (int)$locationId,
                $this->safeText($_POST['sales_channel'] ?? 'POS', 60, 'POS'),
                $this->safeText($_POST['customer_name'] ?? '', 150, null),
                (int)$user['id'],
            ]);
            $orderId = (int)$this->pdo->lastInsertId();
            $productStmt = $this->pdo->prepare('SELECT id, selling_price, unit_cost FROM products WHERE id = ? AND is_active = 1');
            $insert = $this->pdo->prepare(
                'INSERT INTO sales_order_items (sales_order_id, product_id, quantity, unit_price, unit_cost)
                 VALUES (?, ?, ?, ?, ?)'
            );
            foreach ($items as $item) {
                $productStmt->execute([$item['product_id']]);
                $product = $productStmt->fetch();
                if (!$product) {
                    throw new RuntimeException('One selected product is no longer available.');
                }
                $insert->execute([$orderId, $item['product_id'], $item['quantity'], $product['selling_price'], $product['unit_cost']]);
            }
            $this->pdo->commit();
            $this->flash('Sales order ' . $number . ' created. Confirm it to reserve stock.', 'success');
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->actionError($exception, 'Could not create sales order.');
        }
        $this->redirect('/orders');
    }

    public function orderAction(string $id, string $action): void
    {
        $user = Auth::requireRole(['admin', 'warehouse_manager', 'store_clerk'], $this->basePath);
        $this->post();
        $service = new StockService($this->pdo);
        try {
            $orderId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$orderId) {
                throw new RuntimeException('Invalid sales order.');
            }
            $orderLocation = $this->pdo->prepare('SELECT location_id FROM sales_orders WHERE id = ?');
            $orderLocation->execute([(int)$orderId]);
            if (!in_array((int)$orderLocation->fetchColumn(), Auth::locationIds($this->pdo), true)) {
                throw new RuntimeException('Location access denied.');
            }
            if ($action === 'confirm') {
                $service->confirmSalesOrder((int)$orderId, (int)$user['id']);
            } elseif ($action === 'pick') {
                $service->markPicking((int)$orderId);
            } elseif ($action === 'pack') {
                $service->markPacked((int)$orderId);
            } elseif ($action === 'ship') {
                Auth::requireRole(['admin', 'warehouse_manager'], $this->basePath);
                $service->shipSalesOrder((int)$orderId, (int)$user['id']);
                $order = $this->pdo->prepare('SELECT order_number, location_id FROM sales_orders WHERE id = ?');
                $order->execute([(int)$orderId]);
                $shipped = $order->fetch();
                if ($shipped) {
                    $this->dispatcher()->dispatch('order.shipped', [
                        'order_number' => $shipped['order_number'],
                        'location_id' => (int)$shipped['location_id'],
                    ]);
                }
            } else {
                throw new RuntimeException('Unknown sales order action.');
            }
            $this->flash('Sales order updated.', 'success');
        } catch (Throwable $exception) {
            $this->actionError($exception, 'Could not update sales order.');
        }
        $this->redirect('/orders');
    }

    public function scanPick(string $id): void
    {
        $user = Auth::requireRole(['admin', 'warehouse_manager', 'store_clerk'], $this->basePath);
        $this->post();
        try {
            $orderId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $location = $this->pdo->prepare('SELECT location_id FROM sales_orders WHERE id = ?');
            $location->execute([(int)$orderId]);
            if (!$orderId || !in_array((int)$location->fetchColumn(), Auth::locationIds($this->pdo), true)) {
                throw new RuntimeException('Location access denied.');
            }
            (new StockService($this->pdo))->scanPick((int)$orderId, trim((string)($_POST['barcode'] ?? '')));
            $this->flash('Picked one unit. Scan the next unit or pack when all lines are complete.', 'success');
        } catch (Throwable $exception) {
            $this->actionError($exception, 'Could not record this pick scan.');
        }
        $this->redirect('/orders');
    }

    public function transfers(): void
    {
        $user = Auth::requireRole(['admin', 'warehouse_manager'], $this->basePath);
        $locationIds = Auth::locationIds($this->pdo);
        if (!$locationIds) {
            $this->render('transfers', ['transfers' => [], 'locations' => [], 'products' => [], 'csrf' => Csrf::token()]);
            return;
        }
        $transfersStmt = $this->pdo->prepare(
            'SELECT t.*, src.name AS source, dst.name AS destination,
                    COUNT(ti.id) AS line_count
             FROM stock_transfers t
             JOIN locations src ON src.id = t.source_location_id
             JOIN locations dst ON dst.id = t.destination_location_id
             LEFT JOIN stock_transfer_items ti ON ti.transfer_id = t.id
             WHERE t.source_location_id IN (' . implode(',', array_fill(0, count($locationIds), '?')) . ')
               AND t.destination_location_id IN (' . implode(',', array_fill(0, count($locationIds), '?')) . ')
             GROUP BY t.id, src.name, dst.name
             ORDER BY t.created_at DESC LIMIT 100'
        );
        $transfersStmt->execute([...$locationIds, ...$locationIds]);
        $transfers = $transfersStmt->fetchAll();
        $locations = $this->locationsForUser((int)$user['id']);
        $productsStmt = $this->pdo->prepare(
            'SELECT s.id AS stock_id, s.product_id, s.batch_id, s.location_id, s.quantity_on_hand,
                    s.quantity_reserved, p.sku, p.name, b.batch_number
             FROM inventory_stock s
             JOIN products p ON p.id = s.product_id
             JOIN product_batches b ON b.id = s.batch_id
             WHERE p.is_active = 1 AND s.quantity_on_hand > 0
               AND s.location_id IN (' . implode(',', array_fill(0, count($locationIds), '?')) . ')
             ORDER BY p.name, b.expiry_date'
        );
        $productsStmt->execute($locationIds);
        $products = $productsStmt->fetchAll();
        $this->render('transfers', compact('transfers', 'locations', 'products') + ['csrf' => Csrf::token()]);
    }

    public function createTransfer(): void
    {
        $user = Auth::requireRole(['admin', 'warehouse_manager'], $this->basePath);
        $this->post();
        try {
            $source = (int)($_POST['source_location_id'] ?? 0);
            $destination = (int)($_POST['destination_location_id'] ?? 0);
            $batchId = (int)($_POST['batch_id'] ?? 0);
            $quantity = filter_var($_POST['quantity'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]);
            if ($source === $destination || !$source || !$destination || !$batchId || !$quantity ||
                !in_array($source, Auth::locationIds($this->pdo), true) ||
                !in_array($destination, Auth::locationIds($this->pdo), true)) {
                throw new RuntimeException('Choose distinct assigned source and destination locations and a valid quantity.');
            }
            $this->pdo->beginTransaction();
            $stmt = $this->pdo->prepare('SELECT product_id FROM product_batches WHERE id = ?');
            $stmt->execute([$batchId]);
            $productId = $stmt->fetchColumn();
            if (!$productId) {
                throw new RuntimeException('Selected batch was not found.');
            }
            $number = $this->reference('TR');
            $this->pdo->prepare(
                'INSERT INTO stock_transfers (transfer_number, source_location_id, destination_location_id, notes, requested_by)
                 VALUES (?, ?, ?, ?, ?)'
            )->execute([$number, $source, $destination, $this->safeText($_POST['notes'] ?? '', 500, null), (int)$user['id']]);
            $transferId = (int)$this->pdo->lastInsertId();
            $this->pdo->prepare(
                'INSERT INTO stock_transfer_items (transfer_id, product_id, batch_id, quantity)
                 VALUES (?, ?, ?, ?)'
            )->execute([$transferId, (int)$productId, $batchId, (int)$quantity]);
            $this->pdo->commit();
            $this->flash('Transfer request ' . $number . ' created.', 'success');
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->actionError($exception, 'Could not create transfer.');
        }
        $this->redirect('/transfers');
    }

    public function transferAction(string $id, string $action): void
    {
        $user = Auth::requireRole(['admin', 'warehouse_manager'], $this->basePath);
        $this->post();
        try {
            $scope = $this->pdo->prepare('SELECT source_location_id, destination_location_id FROM stock_transfers WHERE id = ?');
            $scope->execute([(int)$id]);
            $transfer = $scope->fetch();
            $allowed = Auth::locationIds($this->pdo);
            if (!$transfer || !in_array((int)$transfer['source_location_id'], $allowed, true) ||
                !in_array((int)$transfer['destination_location_id'], $allowed, true)) {
                throw new RuntimeException('Location access denied.');
            }
            $service = new StockService($this->pdo);
            if ($action === 'dispatch') {
                $service->dispatchTransfer((int)$id, (int)$user['id']);
                $items = $this->pdo->prepare(
                    'SELECT i.product_id, t.source_location_id AS location_id
                     FROM stock_transfer_items i JOIN stock_transfers t ON t.id = i.transfer_id WHERE t.id = ?'
                );
                $items->execute([(int)$id]);
                foreach ($items->fetchAll() as $item) {
                    $this->notifyLowStock((int)$item['product_id'], (int)$item['location_id']);
                }
            } elseif ($action === 'receive') {
                $service->receiveTransfer((int)$id, (int)$user['id']);
                $items = $this->pdo->prepare(
                    'SELECT i.product_id, t.destination_location_id AS location_id
                     FROM stock_transfer_items i JOIN stock_transfers t ON t.id = i.transfer_id WHERE t.id = ?'
                );
                $items->execute([(int)$id]);
                foreach ($items->fetchAll() as $item) {
                    $this->notifyLowStock((int)$item['product_id'], (int)$item['location_id']);
                }
            } else {
                throw new RuntimeException('Unknown transfer action.');
            }
            $this->flash('Transfer updated.', 'success');
        } catch (Throwable $exception) {
            $this->actionError($exception, 'Could not update transfer.');
        }
        $this->redirect('/transfers');
    }

    public function returns(): void
    {
        Auth::requireRole(['admin', 'warehouse_manager'], $this->basePath);
        $locationsAllowed = Auth::locationIds($this->pdo);
        $ordersStmt = $this->pdo->prepare(
            "SELECT soi.id, so.order_number, p.id AS product_id, p.name, p.sku, soi.quantity, so.location_id, so.status
             FROM sales_order_items soi
             JOIN sales_orders so ON so.id = soi.sales_order_id
             JOIN products p ON p.id = soi.product_id
             WHERE so.status IN ('Shipped','Delivered','Returned')
               AND so.location_id IN (" . implode(',', array_fill(0, max(1, count($locationsAllowed)), '?')) . ")
             ORDER BY so.shipped_at DESC LIMIT 200"
        );
        $ordersStmt->execute($locationsAllowed ?: [-1]);
        $orders = $ordersStmt->fetchAll();
        $batches = $this->pdo->query('SELECT id, product_id, batch_number FROM product_batches ORDER BY batch_number')->fetchAll();
        $locations = $this->locationsForUser((int)Auth::user()['id']);
        $this->render('returns', compact('orders', 'batches', 'locations') + ['csrf' => Csrf::token()]);
    }

    public function processReturn(): void
    {
        $user = Auth::requireRole(['admin', 'warehouse_manager'], $this->basePath);
        $this->post();
        try {
            $orderItemId = (int)($_POST['sales_order_item_id'] ?? 0);
            $locationId = (int)($_POST['location_id'] ?? 0);
            $batchId = (int)($_POST['batch_id'] ?? 0);
            $quantity = filter_var($_POST['quantity'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]);
            if (!$orderItemId || !$locationId || !$batchId || !$quantity ||
                !in_array($locationId, Auth::locationIds($this->pdo), true)) {
                throw new RuntimeException('Complete the return details with a permitted location.');
            }
            $orderScope = $this->pdo->prepare(
                'SELECT so.location_id FROM sales_order_items soi
                 JOIN sales_orders so ON so.id = soi.sales_order_id WHERE soi.id = ?'
            );
            $orderScope->execute([$orderItemId]);
            if (!in_array((int)$orderScope->fetchColumn(), Auth::locationIds($this->pdo), true)) {
                throw new RuntimeException('The sales order is outside your assigned locations.');
            }
            (new StockService($this->pdo))->processReturn(
                $orderItemId, $locationId, $batchId, (int)$quantity,
                ($_POST['inspection'] ?? '') === 'RESTOCKABLE',
                (int)$user['id'],
                $this->safeText($_POST['note'] ?? '', 255, '')
            );
            $this->flash('Return inspection recorded.', 'success');
        } catch (Throwable $exception) {
            $this->actionError($exception, 'Could not process return.');
        }
        $this->redirect('/returns');
    }

    public function adjustStock(): void
    {
        $user = Auth::requireRole(['admin', 'warehouse_manager'], $this->basePath);
        $this->post();
        try {
            $productId = (int)($_POST['product_id'] ?? 0);
            $locationId = (int)($_POST['location_id'] ?? 0);
            $batchId = (int)($_POST['batch_id'] ?? 0);
            $delta = filter_var($_POST['quick_delta'] ?? ($_POST['delta'] ?? ''), FILTER_VALIDATE_INT);
            if (!$productId || !$locationId || !$batchId || $delta === false || $delta === 0 ||
                !in_array($locationId, Auth::locationIds($this->pdo), true)) {
                throw new RuntimeException('Enter a non-zero stock change for one of your locations.');
            }
            (new StockService($this->pdo))->adjust(
                $productId, $locationId, $batchId, $delta, (int)$user['id'],
                $this->safeText($_POST['note'] ?? 'Manual adjustment', 255, 'Manual adjustment')
            );
            $this->notifyLowStock($productId, $locationId);
            $this->flash('Inventory adjustment recorded.', 'success');
        } catch (Throwable $exception) {
            $this->actionError($exception, 'Could not adjust inventory.');
        }
        $filters = [
            'q' => trim((string)($_POST['return_q'] ?? '')),
            'category' => trim((string)($_POST['return_category'] ?? '')),
            'status' => trim((string)($_POST['return_status'] ?? 'all')),
            'sort' => trim((string)($_POST['return_sort'] ?? 'name')),
            'location' => trim((string)($_POST['return_location'] ?? '')),
        ];
        $this->redirect('/products?' . http_build_query(array_filter($filters, static fn ($value) => $value !== '')));
    }

    private function submittedItems(): array
    {
        $products = $_POST['product_id'] ?? [];
        $quantities = $_POST['quantity'] ?? [];
        if (!is_array($products) || !is_array($quantities)) {
            throw new RuntimeException('Invalid order items.');
        }
        $items = [];
        foreach (array_slice($products, 0, 30) as $index => $productId) {
            $productId = filter_var($productId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $quantity = filter_var($quantities[$index] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]);
            if (!$productId && !$quantity) {
                continue;
            }
            if (!$productId || !$quantity) {
                throw new RuntimeException('Each order line needs a product and a whole quantity.');
            }
            $items[] = ['product_id' => (int)$productId, 'quantity' => (int)$quantity];
        }
        return $items;
    }

    private function locationsForUser(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT l.id, l.name FROM locations l JOIN user_locations ul ON ul.location_id = l.id
             WHERE ul.user_id = ? AND l.is_active = 1 ORDER BY ul.is_default DESC, l.name'
        );
        $stmt->execute([$userId]);
        return array_map(static function (array $row): array {
            $row['id'] = (int)$row['id'];
            return $row;
        }, $stmt->fetchAll());
    }

    private function reference(string $prefix): string
    {
        return $prefix . '-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    private function safeText(mixed $value, int $maxLength, ?string $default): ?string
    {
        $text = trim((string)$value);
        if ($text === '') {
            return $default;
        }
        if (mb_strlen($text) > $maxLength) {
            throw new RuntimeException('One of the notes or labels is too long.');
        }
        return $text;
    }

    private function actionError(Throwable $exception, string $fallback): void
    {
        if (!$exception instanceof RuntimeException) {
            error_log($exception->getMessage());
        }
        $this->flash($exception instanceof RuntimeException ? $exception->getMessage() : $fallback, 'danger');
    }

    private function notifyLowStock(int $productId, int $locationId): void
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.sku, p.name, l.name AS location,
                    COALESCE(SUM(s.quantity_on_hand - s.quantity_reserved), 0) AS available,
                    COALESCE(rr.reorder_point, p.reorder_point) AS reorder_point
             FROM products p CROSS JOIN locations l
             LEFT JOIN inventory_reorder_rules rr ON rr.product_id = p.id AND rr.location_id = l.id
             LEFT JOIN inventory_stock s ON s.product_id = p.id AND s.location_id = l.id
             WHERE p.id = ? AND l.id = ?
             GROUP BY p.id, l.id, rr.reorder_point, p.reorder_point'
        );
        $stmt->execute([$productId, $locationId]);
        $stock = $stmt->fetch();
        if ($stock && (int)$stock['available'] <= (int)$stock['reorder_point']) {
            $this->dispatcher()->dispatch('stock.low', [
                'sku' => $stock['sku'],
                'product' => $stock['name'],
                'location' => $stock['location'],
                'available' => (int)$stock['available'],
                'reorder_point' => (int)$stock['reorder_point'],
            ]);
        }
    }

    private function dispatcher(): WebhookDispatcher
    {
        return new WebhookDispatcher($this->pdo, (string)(getenv('IMS_APP_KEY') ?: ''));
    }
}
