<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

final class StockService
{
    public function __construct(private PDO $pdo)
    {
    }

    public function adjust(
        int $productId,
        int $locationId,
        int $batchId,
        int $delta,
        int $userId,
        string $note,
        ?string $referenceType = null,
        ?int $referenceId = null,
        string $type = 'ADJUSTMENT'
    ): void {
        if ($delta === 0 || !in_array($type, ['RECEIVE', 'SALE', 'TRANSFER_IN', 'TRANSFER_OUT', 'RETURN', 'ADJUSTMENT', 'PRODUCTION'], true)) {
            throw new RuntimeException('Invalid stock movement.');
        }

        $this->transaction(function () use ($productId, $locationId, $batchId, $delta, $userId, $note, $referenceType, $referenceId, $type): void {
            $this->adjustLocked($productId, $locationId, $batchId, $delta, $userId, $note, $referenceType, $referenceId, $type);
        });
    }

    public function receivePurchaseOrderItem(
        int $itemId,
        int $quantity,
        string $batchNumber,
        ?string $expiryDate,
        int $userId,
        ?string $serialNumber = null,
        string $scannedCode = '',
        ?string $lotNumber = null
    ): void
    {
        if ($quantity < 1 || $quantity > 1000000 || !preg_match('/\A[A-Za-z0-9._-]{1,80}\z/', $batchNumber)) {
            throw new RuntimeException('Enter a valid received quantity and batch number.');
        }
        if ($lotNumber !== null && $lotNumber !== '' && !preg_match('/\A[A-Za-z0-9._-]{1,80}\z/', $lotNumber)) {
            throw new RuntimeException('Enter a valid lot number.');
        }
        if ($expiryDate !== null && $expiryDate !== '' && !$this->validDate($expiryDate)) {
            throw new RuntimeException('Enter a valid batch expiry date.');
        }

        $this->transaction(function () use ($itemId, $quantity, $batchNumber, $expiryDate, $userId, $serialNumber, $scannedCode, $lotNumber): void {
            $stmt = $this->pdo->prepare(
                'SELECT poi.id, poi.product_id, p.track_serial, p.sku, p.barcode,
                        poi.quantity_ordered, poi.quantity_received,
                        po.id AS order_id, po.location_id, po.status
                 FROM purchase_order_items poi
                 JOIN purchase_orders po ON po.id = poi.purchase_order_id
                 JOIN products p ON p.id = poi.product_id
                 WHERE poi.id = ? FOR UPDATE'
            );
            $stmt->execute([$itemId]);
            $line = $stmt->fetch();
            if (!$line || in_array($line['status'], ['Draft', 'Completed', 'Cancelled'], true)) {
                throw new RuntimeException('This purchase order line cannot receive stock.');
            }
            if ($scannedCode !== '' && strlen($scannedCode) <= 128 &&
                $scannedCode !== $line['sku'] && $scannedCode !== $line['barcode']) {
                throw new RuntimeException('Scanned barcode does not match the purchase order product.');
            }
            if (strlen($scannedCode) > 128) {
                throw new RuntimeException('Scanned code is too long.');
            }
            if ($quantity > (int)$line['quantity_ordered'] - (int)$line['quantity_received']) {
                throw new RuntimeException('Received quantity exceeds the outstanding order quantity.');
            }
            if ($serialNumber !== null && !preg_match('/\A[A-Za-z0-9._-]{1,120}\z/', $serialNumber)) {
                throw new RuntimeException('Enter a valid serial number.');
            }
            if ((int)$line['track_serial'] === 1 &&
                ($quantity !== 1 || $serialNumber === null || !preg_match('/\A[A-Za-z0-9._-]{1,120}\z/', $serialNumber))) {
                throw new RuntimeException('Serial-tracked products must be received one unit at a time with a valid serial number.');
            }
            if ((int)$line['track_serial'] === 1) {
                $existingBatch = $this->pdo->prepare(
                    'SELECT 1 FROM product_batches WHERE product_id = ? AND batch_number = ? FOR UPDATE'
                );
                $existingBatch->execute([(int)$line['product_id'], $batchNumber]);
                if ($existingBatch->fetchColumn()) {
                    throw new RuntimeException('Use a new batch number for each serial-tracked unit.');
                }
            }

            $batch = $this->pdo->prepare(
                'INSERT INTO product_batches (product_id, batch_number, lot_number, expiry_date, serial_number)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)'
            );
            $batch->execute([(int)$line['product_id'], $batchNumber, $lotNumber ?: null, $expiryDate ?: null, $serialNumber]);
            $batchId = (int)$this->pdo->lastInsertId();
            $this->adjustLocked(
                (int)$line['product_id'],
                (int)$line['location_id'],
                $batchId,
                $quantity,
                $userId,
                'Received against ' . $line['order_id'],
                'purchase_order',
                (int)$line['order_id'],
                'RECEIVE'
            );

            $this->pdo->prepare('UPDATE purchase_order_items SET quantity_received = quantity_received + ? WHERE id = ?')
                ->execute([$quantity, $itemId]);
            $status = $this->pdo->prepare(
                'SELECT SUM(quantity_received) AS received, SUM(quantity_ordered) AS ordered
                 FROM purchase_order_items WHERE purchase_order_id = ?'
            );
            $status->execute([(int)$line['order_id']]);
            $totals = $status->fetch();
            $nextStatus = (int)$totals['received'] >= (int)$totals['ordered']
                ? 'Completed'
                : ((int)$totals['received'] > 0 ? 'Partially Received' : 'Ordered');
            $this->pdo->prepare('UPDATE purchase_orders SET status = ? WHERE id = ?')
                ->execute([$nextStatus, (int)$line['order_id']]);
        });
    }

    public function confirmSalesOrder(int $orderId, int $userId): void
    {
        $this->transaction(function () use ($orderId): void {
            $order = $this->lockSalesOrder($orderId);
            if (!$order || $order['status'] !== 'Pending') {
                throw new RuntimeException('Only pending orders can be confirmed.');
            }
            $items = $this->pdo->prepare(
                'SELECT id, product_id, quantity FROM sales_order_items
                 WHERE sales_order_id = ? ORDER BY id FOR UPDATE'
            );
            $items->execute([$orderId]);
            foreach ($items->fetchAll() as $item) {
                $this->allocateFefo(
                    (int)$item['id'],
                    (int)$item['product_id'],
                    (int)$order['location_id'],
                    (int)$item['quantity']
                );
            }
            $this->pdo->prepare("UPDATE sales_orders SET status = 'Confirmed' WHERE id = ?")->execute([$orderId]);
        });
    }

    public function createConfirmedOrder(array $order, array $items, int $userId): int
    {
        if (!$items || count($items) > 100) {
            throw new RuntimeException('An external order must contain between 1 and 100 lines.');
        }
        return $this->transaction(function () use ($order, $items, $userId): int {
            $stmt = $this->pdo->prepare(
                "INSERT INTO sales_orders
                 (order_number, location_id, status, sales_channel, customer_name, external_reference, created_by)
                 VALUES (?, ?, 'Pending', ?, ?, ?, ?)"
            );
            $stmt->execute([
                $this->reference('SO'),
                $order['location_id'],
                $order['sales_channel'],
                $order['customer_name'],
                $order['external_reference'],
                $userId,
            ]);
            $orderId = (int)$this->pdo->lastInsertId();
            $productStmt = $this->pdo->prepare('SELECT id, selling_price, unit_cost FROM products WHERE sku = ? AND is_active = 1');
            $insertItem = $this->pdo->prepare(
                'INSERT INTO sales_order_items (sales_order_id, product_id, quantity, unit_price, unit_cost)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $products = [];
            $seenSkus = [];
            foreach ($items as $item) {
                if (!is_array($item) || !isset($item['sku'], $item['quantity']) ||
                    !is_string($item['sku']) || !preg_match('/\A[A-Za-z0-9._-]{1,64}\z/', $item['sku'])) {
                    throw new RuntimeException('External order line has an invalid SKU or quantity.');
                }
                if (isset($seenSkus[strtolower($item['sku'])])) {
                    throw new RuntimeException('External order has duplicate SKU lines.');
                }
                $seenSkus[strtolower($item['sku'])] = true;
                $productStmt->execute([$item['sku']]);
                $product = $productStmt->fetch();
                if (!$product) {
                    throw new RuntimeException('Unknown SKU: ' . $item['sku']);
                }
                $quantity = filter_var($item['quantity'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]);
                if (!$quantity) {
                    throw new RuntimeException('External order line has an invalid quantity.');
                }
                $insertItem->execute([$orderId, (int)$product['id'], (int)$quantity, $product['selling_price'], $product['unit_cost']]);
                $products[] = ['product_id' => (int)$product['id'], 'quantity' => (int)$quantity];
            }
            foreach ($products as $product) {
                $itemIdStmt = $this->pdo->prepare(
                    'SELECT id FROM sales_order_items WHERE sales_order_id = ? AND product_id = ?'
                );
                $itemIdStmt->execute([$orderId, $product['product_id']]);
                $this->allocateFefo(
                    (int)$itemIdStmt->fetchColumn(),
                    $product['product_id'],
                    (int)$order['location_id'],
                    $product['quantity']
                );
            }
            $this->pdo->prepare("UPDATE sales_orders SET status = 'Confirmed' WHERE id = ?")->execute([$orderId]);
            return $orderId;
        });
    }

    public function markPicking(int $orderId): void
    {
        $this->changeSalesOrderStatus($orderId, 'Confirmed', 'Picking');
    }

    public function markPacked(int $orderId): void
    {
        $this->changeSalesOrderStatus($orderId, 'Picking', 'Packing');
    }

    public function scanPick(int $orderId, string $code): void
    {
        $code = trim($code);
        if ($code === '' || strlen($code) > 128) {
            throw new RuntimeException('Scan a valid product barcode or SKU.');
        }
        $this->transaction(function () use ($orderId, $code): void {
            $order = $this->lockSalesOrder($orderId);
            if (!$order || $order['status'] !== 'Picking') {
                throw new RuntimeException('The order is not in the picking stage.');
            }
            $item = $this->pdo->prepare(
                'SELECT soi.id, soi.quantity, soi.picked_quantity
                 FROM sales_order_items soi JOIN products p ON p.id = soi.product_id
                 WHERE soi.sales_order_id = ? AND (p.sku = ? OR p.barcode = ?)
                 FOR UPDATE'
            );
            $item->execute([$orderId, $code, $code]);
            $line = $item->fetch();
            if (!$line) {
                throw new RuntimeException('Scanned SKU is not part of this sales order.');
            }
            if ((int)$line['picked_quantity'] >= (int)$line['quantity']) {
                throw new RuntimeException('The required quantity for this SKU is already picked.');
            }
            $this->pdo->prepare('UPDATE sales_order_items SET picked_quantity = picked_quantity + 1 WHERE id = ?')
                ->execute([(int)$line['id']]);
        });
    }

    public function shipSalesOrder(int $orderId, int $userId): void
    {
        $this->transaction(function () use ($orderId, $userId): void {
            $order = $this->lockSalesOrder($orderId);
            if (!$order || $order['status'] !== 'Packing') {
                throw new RuntimeException('Only packed orders can be shipped.');
            }
            $allocations = $this->pdo->prepare(
                'SELECT a.quantity, a.sales_order_item_id, s.id AS stock_id,
                        s.product_id, s.location_id, s.batch_id, s.quantity_on_hand, s.quantity_reserved
                 FROM sales_order_allocations a
                 JOIN sales_order_items soi ON soi.id = a.sales_order_item_id
                 JOIN inventory_stock s ON s.id = a.stock_id
                 WHERE soi.sales_order_id = ?
                 ORDER BY s.id FOR UPDATE'
            );
            $allocations->execute([$orderId]);
            foreach ($allocations->fetchAll() as $allocation) {
                $quantity = (int)$allocation['quantity'];
                if ((int)$allocation['quantity_on_hand'] < $quantity || (int)$allocation['quantity_reserved'] < $quantity) {
                    throw new RuntimeException('Reserved stock changed before shipment; re-check the order.');
                }
                $this->pdo->prepare(
                    'UPDATE inventory_stock
                     SET quantity_on_hand = quantity_on_hand - ?, quantity_reserved = quantity_reserved - ?
                     WHERE id = ?'
                )->execute([$quantity, $quantity, (int)$allocation['stock_id']]);
                $this->recordMovement(
                    (int)$allocation['product_id'],
                    (int)$allocation['location_id'],
                    (int)$allocation['batch_id'],
                    $userId,
                    'SALE',
                    'sales_order',
                    $orderId,
                    -$quantity,
                    (int)$allocation['quantity_on_hand'],
                    (int)$allocation['quantity_on_hand'] - $quantity,
                    'Sales order ' . $order['order_number'] . ' shipped'
                );
            }
            $this->pdo->prepare("UPDATE sales_orders SET status = 'Shipped', shipped_at = NOW() WHERE id = ?")
                ->execute([$orderId]);
        });
    }

    public function dispatchTransfer(int $transferId, int $userId): void
    {
        $this->transaction(function () use ($transferId, $userId): void {
            $transfer = $this->lockTransfer($transferId);
            if (!$transfer || $transfer['status'] !== 'Requested') {
                throw new RuntimeException('Only requested transfers can be dispatched.');
            }
            $items = $this->pdo->prepare('SELECT * FROM stock_transfer_items WHERE transfer_id = ? ORDER BY id FOR UPDATE');
            $items->execute([$transferId]);
            foreach ($items->fetchAll() as $item) {
                $this->adjustLocked(
                    (int)$item['product_id'],
                    (int)$transfer['source_location_id'],
                    (int)$item['batch_id'],
                    -(int)$item['quantity'],
                    $userId,
                    'Transfer ' . $transfer['transfer_number'] . ' dispatched',
                    'stock_transfer',
                    $transferId,
                    'TRANSFER_OUT'
                );
            }
            $this->pdo->prepare("UPDATE stock_transfers SET status = 'In Transit', dispatched_at = NOW() WHERE id = ?")
                ->execute([$transferId]);
        });
    }

    public function receiveTransfer(int $transferId, int $userId): void
    {
        $this->transaction(function () use ($transferId, $userId): void {
            $transfer = $this->lockTransfer($transferId);
            if (!$transfer || $transfer['status'] !== 'In Transit') {
                throw new RuntimeException('Only in-transit transfers can be received.');
            }
            $items = $this->pdo->prepare('SELECT * FROM stock_transfer_items WHERE transfer_id = ? ORDER BY id FOR UPDATE');
            $items->execute([$transferId]);
            foreach ($items->fetchAll() as $item) {
                $this->adjustLocked(
                    (int)$item['product_id'],
                    (int)$transfer['destination_location_id'],
                    (int)$item['batch_id'],
                    (int)$item['quantity'],
                    $userId,
                    'Transfer ' . $transfer['transfer_number'] . ' received',
                    'stock_transfer',
                    $transferId,
                    'TRANSFER_IN'
                );
                $this->pdo->prepare('UPDATE stock_transfer_items SET received_quantity = quantity WHERE id = ?')
                    ->execute([(int)$item['id']]);
            }
            $this->pdo->prepare("UPDATE stock_transfers SET status = 'Received', received_at = NOW() WHERE id = ?")
                ->execute([$transferId]);
        });
    }

    public function processReturn(
        int $orderItemId,
        int $locationId,
        int $batchId,
        int $quantity,
        bool $restockable,
        int $userId,
        string $note
    ): void {
        if ($quantity < 1 || $quantity > 1000000) {
            throw new RuntimeException('Enter a valid return quantity.');
        }
        $this->transaction(function () use ($orderItemId, $locationId, $batchId, $quantity, $restockable, $userId, $note): void {
            $stmt = $this->pdo->prepare(
                'SELECT soi.id, soi.product_id, soi.quantity, so.id AS order_id, so.status AS order_status,
                        (SELECT COALESCE(SUM(ri.quantity), 0)
                         FROM rma_items ri JOIN returns r ON r.id = ri.return_id
                         WHERE ri.sales_order_item_id = soi.id AND ri.batch_id = ?) AS returned_quantity,
                        (SELECT COALESCE(SUM(a.quantity), 0)
                         FROM sales_order_allocations a JOIN inventory_stock s ON s.id = a.stock_id
                         WHERE a.sales_order_item_id = soi.id AND s.batch_id = ?) AS allocated_quantity
                 FROM sales_order_items soi
                 JOIN sales_orders so ON so.id = soi.sales_order_id
                 WHERE soi.id = ? FOR UPDATE'
            );
            $stmt->execute([$batchId, $batchId, $orderItemId]);
            $item = $stmt->fetch();
            if (!$item || !in_array($item['order_status'], ['Shipped', 'Delivered', 'Returned'], true) ||
                (int)$item['allocated_quantity'] === 0 ||
                $quantity > (int)$item['allocated_quantity'] - (int)$item['returned_quantity']) {
                throw new RuntimeException('Return quantity exceeds the shipped quantity for this batch.');
            }
            $batchCheck = $this->pdo->prepare('SELECT 1 FROM product_batches WHERE id = ? AND product_id = ? FOR UPDATE');
            $batchCheck->execute([$batchId, (int)$item['product_id']]);
            if (!$batchCheck->fetchColumn()) {
                throw new RuntimeException('Selected batch does not belong to this returned product.');
            }
            $this->pdo->prepare(
                "INSERT INTO returns (rma_number, sales_order_id, location_id, status, created_by)
                 VALUES (?, ?, ?, 'Completed', ?)"
            )->execute([$this->reference('RMA'), (int)$item['order_id'], $locationId, $userId]);
            $returnId = (int)$this->pdo->lastInsertId();
            $inspection = $restockable ? 'RESTOCKABLE' : 'DAMAGED';
            $this->pdo->prepare(
                'INSERT INTO rma_items (return_id, sales_order_item_id, batch_id, quantity, inspection, note)
                 VALUES (?, ?, ?, ?, ?, ?)'
            )->execute([$returnId, $orderItemId, $batchId, $quantity, $inspection, $note]);

            if ($restockable) {
                $this->adjustLocked(
                    (int)$item['product_id'],
                    $locationId,
                    $batchId,
                    $quantity,
                    $userId,
                    $note !== '' ? $note : 'Restockable customer return',
                    'return',
                    $returnId,
                    'RETURN'
                );
            } else {
                $this->recordMovement(
                    (int)$item['product_id'],
                    $locationId,
                    $batchId,
                    $userId,
                    'RETURN',
                    'return',
                    $returnId,
                    0,
                    null,
                    null,
                    $note !== '' ? $note : 'Damaged return; not restocked'
                );
            }
        });
    }

    private function allocateFefo(int $orderItemId, int $productId, int $locationId, int $required): void
    {
        $stocks = $this->pdo->prepare(
            'SELECT s.id, s.batch_id, s.quantity_on_hand, s.quantity_reserved
             FROM inventory_stock s
             JOIN product_batches b ON b.id = s.batch_id
             WHERE s.product_id = ? AND s.location_id = ?
               AND (b.expiry_date IS NULL OR b.expiry_date >= CURDATE())
               AND s.quantity_on_hand > s.quantity_reserved
             ORDER BY CASE WHEN b.expiry_date IS NULL THEN 1 ELSE 0 END, b.expiry_date, b.id
             FOR UPDATE'
        );
        $stocks->execute([$productId, $locationId]);
        $remaining = $required;
        foreach ($stocks->fetchAll() as $stock) {
            $available = (int)$stock['quantity_on_hand'] - (int)$stock['quantity_reserved'];
            $allocate = min($remaining, $available);
            if ($allocate < 1) {
                continue;
            }
            $this->pdo->prepare('UPDATE inventory_stock SET quantity_reserved = quantity_reserved + ? WHERE id = ?')
                ->execute([$allocate, (int)$stock['id']]);
            $this->pdo->prepare(
                'INSERT INTO sales_order_allocations (sales_order_item_id, stock_id, quantity) VALUES (?, ?, ?)'
            )->execute([$orderItemId, (int)$stock['id'], $allocate]);
            $remaining -= $allocate;
            if ($remaining === 0) {
                break;
            }
        }
        if ($remaining > 0) {
            throw new RuntimeException('Insufficient available, non-expired stock to reserve this order.');
        }
    }

    private function adjustLocked(
        int $productId,
        int $locationId,
        int $batchId,
        int $delta,
        int $userId,
        string $note,
        ?string $referenceType,
        ?int $referenceId,
        string $type
    ): void {
        $valid = $this->pdo->prepare(
            'SELECT 1 FROM product_batches WHERE id = ? AND product_id = ? FOR UPDATE'
        );
        $valid->execute([$batchId, $productId]);
        if (!$valid->fetchColumn()) {
            throw new RuntimeException('Batch does not belong to this product.');
        }

        $this->pdo->prepare(
            'INSERT INTO inventory_stock (product_id, location_id, batch_id)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)'
        )->execute([$productId, $locationId, $batchId]);
        $stockStmt = $this->pdo->prepare(
            'SELECT id, quantity_on_hand, quantity_reserved
             FROM inventory_stock WHERE product_id = ? AND location_id = ? AND batch_id = ? FOR UPDATE'
        );
        $stockStmt->execute([$productId, $locationId, $batchId]);
        $stock = $stockStmt->fetch();
        $before = (int)$stock['quantity_on_hand'];
        $after = $before + $delta;
        if ($after < 0 || $after > 4294967295 || $after < (int)$stock['quantity_reserved']) {
            throw new RuntimeException('Stock cannot go below reserved inventory or zero.');
        }
        $this->pdo->prepare('UPDATE inventory_stock SET quantity_on_hand = ? WHERE id = ?')
            ->execute([$after, (int)$stock['id']]);
        $this->recordMovement(
            $productId,
            $locationId,
            $batchId,
            $userId,
            $type,
            $referenceType,
            $referenceId,
            $delta,
            $before,
            $after,
            $note
        );
    }

    private function recordMovement(
        int $productId,
        int $locationId,
        int $batchId,
        ?int $userId,
        string $type,
        ?string $referenceType,
        ?int $referenceId,
        int $quantityChange,
        ?int $quantityBefore,
        ?int $quantityAfter,
        string $note
    ): void {
        $stmt = $this->pdo->prepare(
            'INSERT INTO stock_movements
             (product_id, location_id, batch_id, user_id, type, reference_type, reference_id,
              quantity_change, quantity_before, quantity_after, note)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $productId,
            $locationId,
            $batchId,
            $userId,
            $type,
            $referenceType,
            $referenceId,
            $quantityChange,
            $quantityBefore,
            $quantityAfter,
            mb_substr(trim($note), 0, 255),
        ]);
    }

    private function lockSalesOrder(int $orderId): array|false
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sales_orders WHERE id = ? FOR UPDATE');
        $stmt->execute([$orderId]);
        return $stmt->fetch();
    }

    private function lockTransfer(int $transferId): array|false
    {
        $stmt = $this->pdo->prepare('SELECT * FROM stock_transfers WHERE id = ? FOR UPDATE');
        $stmt->execute([$transferId]);
        return $stmt->fetch();
    }

    private function changeSalesOrderStatus(int $orderId, string $from, string $to): void
    {
        $this->transaction(function () use ($orderId, $from, $to): void {
            $order = $this->lockSalesOrder($orderId);
            if (!$order || $order['status'] !== $from) {
                throw new RuntimeException('This order is not ready for the requested workflow step.');
            }
            if ($to === 'Packing') {
                $incomplete = $this->pdo->prepare(
                    'SELECT COUNT(*) FROM sales_order_items WHERE sales_order_id = ? AND picked_quantity < quantity'
                );
                $incomplete->execute([$orderId]);
                if ((int)$incomplete->fetchColumn() > 0) {
                    throw new RuntimeException('Scan the full ordered quantity of every product before packing.');
                }
            }
            $this->pdo->prepare('UPDATE sales_orders SET status = ? WHERE id = ?')->execute([$to, $orderId]);
        });
    }

    private function transaction(callable $callback): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $callback();
            $this->pdo->commit();
            return $result;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    private function reference(string $prefix): string
    {
        return $prefix . '-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    private function validDate(string $date): bool
    {
        if (!preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $date)) {
            return false;
        }
        [$year, $month, $day] = array_map('intval', explode('-', $date));
        return checkdate($month, $day, $year);
    }
}
