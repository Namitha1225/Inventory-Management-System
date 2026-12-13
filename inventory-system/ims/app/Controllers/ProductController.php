<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Models\ProductModel;
use PDOException;
use RuntimeException;

final class ProductController extends Controller
{
    public function index(): void
    {
        $user = Auth::requireUser($this->basePath);
        $locations = $this->accessibleLocations((int)$user['id']);
        $locationId = filter_var($_GET['location'] ?? ($locations[0]['id'] ?? ''), FILTER_VALIDATE_INT);
        if ($locationId === false || ($locationId && !in_array((int)$locationId, array_column($locations, 'id'), true))) {
            http_response_code(403);
            exit('Location access denied.');
        }
        $categoryId = filter_var($_GET['category'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $status = (string)($_GET['status'] ?? 'all');
        $sort = (string)($_GET['sort'] ?? 'name');
        if (!in_array($status, ['all', 'in_stock', 'low_stock', 'out_of_stock'], true)) {
            $status = 'all';
        }
        if (!in_array($sort, ['name', 'sku', 'price_low', 'price_high', 'stock_low', 'stock_high'], true)) {
            $sort = 'name';
        }
        $search = trim((string)($_GET['q'] ?? ''));
        $products = (new ProductModel($this->pdo))->all(
            $locationId ?: null,
            $search,
            $categoryId === false ? null : $categoryId,
            $status,
            $sort
        );
        $stockOptions = [];
        if ($locationId) {
            $batchStmt = $this->pdo->prepare(
                'SELECT s.product_id, s.batch_id, b.batch_number, s.quantity_on_hand, s.quantity_reserved
                 FROM inventory_stock s JOIN product_batches b ON b.id = s.batch_id
                 WHERE s.location_id = ? ORDER BY s.product_id, b.expiry_date, b.batch_number'
            );
            $batchStmt->execute([(int)$locationId]);
            foreach ($batchStmt->fetchAll() as $row) {
                $stockOptions[(int)$row['product_id']][] = $row;
            }
        }
        $categories = $this->pdo->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();
        $suppliers = $this->pdo->query('SELECT id, name FROM suppliers WHERE is_active = 1 ORDER BY name')->fetchAll();
        $canManage = in_array($user['role'], ['admin', 'warehouse_manager'], true);
        $showCost = $user['role'] !== 'store_clerk';
        if (!$showCost) {
            foreach ($products as &$product) {
                unset($product['unit_cost']);
            }
            unset($product);
        }
        $this->render('products', compact('products', 'locations', 'locationId', 'categories', 'suppliers', 'canManage', 'stockOptions', 'showCost', 'search', 'categoryId', 'status', 'sort') + [
            'csrf' => Csrf::token(),
        ]);
    }

    public function store(): void
    {
        $user = Auth::requireRole(['admin', 'warehouse_manager'], $this->basePath);
        $this->post();
        try {
            $id = (new ProductModel($this->pdo))->create($this->validatedInput());
            $this->flash('Product created. Add its starting quantity through Receiving.', 'success');
            $this->redirect('/products?focus=' . $id);
        } catch (RuntimeException $exception) {
            $this->flash($exception->getMessage(), 'danger');
            $this->redirect('/products');
        } catch (PDOException $exception) {
            error_log($exception->getMessage());
            $this->flash($exception->getCode() === '23000' ? 'SKU or barcode already exists.' : 'Product could not be saved.', 'danger');
            $this->redirect('/products');
        }
    }

    public function update(string $id): void
    {
        Auth::requireRole(['admin', 'warehouse_manager'], $this->basePath);
        $this->post();
        try {
            (new ProductModel($this->pdo))->update((int)$id, $this->validatedInput());
            $this->flash('Product updated.', 'success');
        } catch (RuntimeException $exception) {
            $this->flash($exception->getMessage(), 'danger');
        } catch (PDOException $exception) {
            error_log($exception->getMessage());
            $this->flash($exception->getCode() === '23000' ? 'SKU or barcode already exists.' : 'Product could not be updated.', 'danger');
        }
        $this->redirect('/products');
    }

    public function archive(string $id): void
    {
        Auth::requireRole(['admin', 'warehouse_manager'], $this->basePath);
        $this->post();
        $productId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$productId) {
            $this->flash('Invalid product.', 'danger');
            $this->redirect('/products');
        }

        $stock = $this->pdo->prepare(
            'SELECT COALESCE(SUM(quantity_on_hand), 0) AS on_hand,
                    COALESCE(SUM(quantity_reserved), 0) AS reserved
             FROM inventory_stock WHERE product_id = ?'
        );
        $stock->execute([$productId]);
        $quantities = $stock->fetch();
        if ((int)$quantities['on_hand'] > 0 || (int)$quantities['reserved'] > 0) {
            $this->flash('A product with on-hand or reserved stock cannot be deleted. Clear its stock first.', 'danger');
            $this->redirect('/products');
        }

        $archive = $this->pdo->prepare('UPDATE products SET is_active = 0 WHERE id = ? AND is_active = 1');
        $archive->execute([$productId]);
        $this->flash($archive->rowCount() ? 'Product deleted from the active catalog; its audit history was retained.' : 'Product was not found or is already deleted.', $archive->rowCount() ? 'success' : 'danger');
        $this->redirect('/products');
    }

    private function validatedInput(): array
    {
        $sku = strtoupper(trim((string)($_POST['sku'] ?? '')));
        $name = trim((string)($_POST['name'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $categoryId = filter_var($_POST['category_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $supplierId = filter_var($_POST['supplier_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $unitCost = filter_var($_POST['unit_cost'] ?? '', FILTER_VALIDATE_FLOAT);
        $sellingPrice = filter_var($_POST['selling_price'] ?? '', FILTER_VALIDATE_FLOAT);
        $reorderPoint = filter_var($_POST['reorder_point'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $reorderQty = filter_var($_POST['reorder_qty'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $barcode = trim((string)($_POST['barcode'] ?? ''));

        if (!preg_match('/\A[A-Z0-9._-]{1,64}\z/', $sku) || $name === '' || mb_strlen($name) > 180) {
            throw new RuntimeException('Enter a valid product name and SKU.');
        }
        if (!$categoryId || !$supplierId || $unitCost === false || $unitCost < 0 ||
            $sellingPrice === false || $sellingPrice < 0 || $reorderPoint === false || $reorderQty === false) {
            throw new RuntimeException('Check the category, supplier, prices and reorder values.');
        }
        if (strlen($barcode) > 128 || strlen($description) > 10000) {
            throw new RuntimeException('Barcode or description is too long.');
        }
        return [
            'category_id' => $categoryId,
            'supplier_id' => $supplierId,
            'sku' => $sku,
            'name' => $name,
            'description' => $description !== '' ? $description : null,
            'unit_cost' => $unitCost,
            'selling_price' => $sellingPrice,
            'reorder_point' => $reorderPoint,
            'reorder_qty' => $reorderQty,
            'barcode' => $barcode !== '' ? $barcode : $sku,
            'qr_code_data' => 'stockroom:sku:' . rawurlencode($sku),
            'track_serial' => isset($_POST['track_serial']) ? 1 : 0,
            'track_batch' => isset($_POST['track_batch']) ? 1 : 0,
        ];
    }

    private function accessibleLocations(int $userId): array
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
}
