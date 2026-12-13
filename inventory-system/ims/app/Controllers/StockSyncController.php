<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Services\StockService;
use App\Services\WebhookDispatcher;
use PDO;
use PDOException;
use Throwable;

final class StockSyncController
{
    public function __construct(private PDO $pdo)
    {
    }

    public function handle(): never
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        try {
            $key = $this->bearerToken();
            if ($key === null || strlen($key) > 200) {
                $this->json(401, ['error' => 'A valid bearer API key is required.']);
            }
            $stmt = $this->pdo->prepare(
                'SELECT id, location_id, created_by FROM api_keys
                 WHERE key_hash = ? AND revoked_at IS NULL
                   AND (expires_at IS NULL OR expires_at > NOW())'
            );
            $stmt->execute([hash('sha256', $key)]);
            $apiKey = $stmt->fetch();
            if (!$apiKey) {
                $this->json(401, ['error' => 'A valid bearer API key is required.']);
            }
            $this->pdo->prepare('UPDATE api_keys SET last_used_at = NOW() WHERE id = ?')->execute([(int)$apiKey['id']]);

            if ($_SERVER['REQUEST_METHOD'] === 'GET') {
                $this->readStock($apiKey);
            }
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $this->createOrder($apiKey);
            }
            $this->json(405, ['error' => 'Use GET or POST.']);
        } catch (Throwable $exception) {
            if (!$exception instanceof \RuntimeException) {
                error_log($exception->getMessage());
            }
            $this->json(500, ['error' => 'Stock sync request failed.']);
        }
    }

    private function readStock(array $apiKey): never
    {
        $rawLocationId = $_GET['location_id'] ?? '';
        $locationId = $rawLocationId === '' ? null : filter_var($rawLocationId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($rawLocationId !== '' && $locationId === false) {
            $this->json(422, ['error' => 'Location ID must be a positive integer.']);
        }
        if ($apiKey['location_id'] !== null) {
            if ($locationId && (int)$locationId !== (int)$apiKey['location_id']) {
                $this->json(403, ['error' => 'API key is not authorized for that location.']);
            }
            $locationId = (int)$apiKey['location_id'];
        }
        $rawSku = $_GET['sku'] ?? '';
        if (!is_string($rawSku) || strlen($rawSku) > 64) {
            $this->json(422, ['error' => 'SKU must be a string of 64 characters or less.']);
        }
        $sku = trim($rawSku);
        $sql = 'SELECT p.sku, p.name, l.code AS location_code,
                       COALESCE(SUM(s.quantity_on_hand), 0) AS on_hand,
                       COALESCE(SUM(s.quantity_reserved), 0) AS reserved,
                       COALESCE(SUM(s.quantity_on_hand - s.quantity_reserved), 0) AS available
                FROM products p
                CROSS JOIN locations l
                LEFT JOIN inventory_stock s ON s.product_id = p.id AND s.location_id = l.id
                WHERE p.is_active = 1 AND l.is_active = 1';
        $params = [];
        if ($locationId) {
            $sql .= ' AND s.location_id = ?';
            $params[] = $locationId;
        }
        if ($sku !== '') {
            $sql .= ' AND p.sku = ?';
            $params[] = $sku;
        }
        $sql .= ' GROUP BY p.id, p.sku, p.name, l.id, l.code ORDER BY p.sku, l.code';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $this->json(200, ['stock' => $stmt->fetchAll()]);
    }

    private function createOrder(array $apiKey): never
    {
        $length = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($length > 1048576) {
            $this->json(413, ['error' => 'Request body is too large.']);
        }
        try {
            $rawBody = (string)file_get_contents('php://input');
            if (strlen($rawBody) > 1048576) {
                $this->json(413, ['error' => 'Request body is too large.']);
            }
            $body = json_decode($rawBody, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $this->json(400, ['error' => 'Request body must be valid JSON.']);
        }
        if (!is_array($body) || array_is_list($body)) {
            $this->json(400, ['error' => 'Request body must be a JSON object.']);
        }
        $rawLocationId = $body['location_id'] ?? $apiKey['location_id'] ?? '';
        $locationId = is_scalar($rawLocationId)
            ? filter_var((string)$rawLocationId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        $externalReference = isset($body['external_reference']) && is_string($body['external_reference'])
            ? trim($body['external_reference'])
            : '';
        $channel = isset($body['sales_channel']) && is_string($body['sales_channel'])
            ? trim($body['sales_channel'])
            : 'Web Store';
        $items = $body['items'] ?? null;
        $customerName = isset($body['customer_name']) && is_string($body['customer_name'])
            ? trim($body['customer_name'])
            : '';
        if (!$locationId || ($apiKey['location_id'] !== null && (int)$locationId !== (int)$apiKey['location_id']) ||
            $externalReference === '' || strlen($externalReference) > 120 || strlen($channel) > 60 ||
            strlen($customerName) > 150 ||
            !is_array($items) || !$items) {
            $this->json(422, ['error' => 'Provide a permitted location, external reference, channel and order items.']);
        }
        try {
            $orderId = (new StockService($this->pdo))->createConfirmedOrder([
                'location_id' => (int)$locationId,
                'sales_channel' => $channel,
                'customer_name' => $customerName ?: null,
                'external_reference' => $externalReference,
            ], $items, (int)$apiKey['created_by']);
            $stmt = $this->pdo->prepare('SELECT order_number, status FROM sales_orders WHERE id = ?');
            $stmt->execute([$orderId]);
            $orderResult = $stmt->fetch();
            $productStmt = $this->pdo->prepare('SELECT product_id FROM sales_order_items WHERE sales_order_id = ?');
            $productStmt->execute([$orderId]);
            foreach ($productStmt->fetchAll(PDO::FETCH_COLUMN) as $productId) {
                $this->notifyLowStock((int)$productId, (int)$locationId);
            }
            $this->json(201, ['order' => $orderResult]);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                $existing = $this->pdo->prepare(
                    'SELECT order_number, status FROM sales_orders WHERE sales_channel = ? AND external_reference = ?'
                );
                $existing->execute([$channel, $externalReference]);
                $order = $existing->fetch();
                if ($order) {
                    $this->json(200, ['order' => $order, 'idempotent_replay' => true]);
                }
            }
            error_log($exception->getMessage());
            $this->json(500, ['error' => 'Could not accept external order.']);
        } catch (\RuntimeException $exception) {
            $this->json(422, ['error' => $exception->getMessage()]);
        } catch (Throwable $exception) {
            error_log($exception->getMessage());
            $this->json(500, ['error' => 'Could not accept external order.']);
        }
    }

    private function bearerToken(): ?string
    {
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        $header = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ??
            $headers['Authorization'] ?? $headers['authorization'] ?? '');
        return preg_match('/\ABearer\s+([A-Za-z0-9_-]+)\z/i', $header, $matches)
            ? $matches[1]
            : null;
    }

    private function notifyLowStock(int $productId, int $locationId): void
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.sku, p.name, l.name AS location,
                    COALESCE(SUM(s.quantity_on_hand - s.quantity_reserved), 0) AS available,
                    COALESCE(rr.reorder_point, p.reorder_point) AS threshold_value
             FROM products p CROSS JOIN locations l
             LEFT JOIN inventory_reorder_rules rr ON rr.product_id = p.id AND rr.location_id = l.id
             LEFT JOIN inventory_stock s ON s.product_id = p.id AND s.location_id = l.id
             WHERE p.id = ? AND l.id = ?
             GROUP BY p.id, l.id, rr.reorder_point, p.reorder_point'
        );
        $stmt->execute([$productId, $locationId]);
        $stock = $stmt->fetch();
        if ($stock && (int)$stock['available'] <= (int)$stock['threshold_value']) {
            (new WebhookDispatcher($this->pdo, (string)(getenv('IMS_APP_KEY') ?: '')))->dispatch('stock.low', [
                'sku' => $stock['sku'],
                'product' => $stock['name'],
                'location' => $stock['location'],
                'available' => (int)$stock['available'],
                'reorder_point' => (int)$stock['threshold_value'],
            ]);
        }
    }

    private function json(int $status, array $body): never
    {
        http_response_code($status);
        echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
}
