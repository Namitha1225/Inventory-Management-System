<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Models\DashboardModel;

final class ReportsController extends Controller
{
    public function index(): void
    {
        Auth::requireRole(['admin', 'warehouse_manager'], $this->basePath);
        $locations = Auth::locationIds($this->pdo);
        if (!$locations) {
            $this->render('reports', [
                'inventoryValue' => 0, 'cogs' => 0, 'turnover' => 0, 'dsi' => null, 'stockouts' => 0,
                'deadStock' => [], 'monthly' => [], 'storage' => 0, 'insurance' => 0,
                'capital' => 0, 'carryingCost' => 0,
            ]);
            return;
        }
        $marks = implode(',', array_fill(0, count($locations), '?'));
        $inventoryStmt = $this->pdo->prepare(
            'SELECT COALESCE(SUM(s.quantity_on_hand * p.unit_cost), 0)
             FROM inventory_stock s JOIN products p ON p.id = s.product_id
             WHERE s.location_id IN (' . $marks . ')'
        );
        $inventoryStmt->execute($locations);
        $inventoryValue = (float)$inventoryStmt->fetchColumn();
        $cogsStmt = $this->pdo->prepare(
            "SELECT COALESCE(SUM(soi.quantity * soi.unit_cost), 0)
             FROM sales_order_items soi JOIN sales_orders so ON so.id = soi.sales_order_id
             WHERE so.status IN ('Shipped','Delivered')
               AND so.shipped_at >= DATE_SUB(CURDATE(), INTERVAL 365 DAY)
               AND so.location_id IN (" . $marks . ')'
        );
        $cogsStmt->execute($locations);
        $cogs = (float)$cogsStmt->fetchColumn();
        $turnover = $inventoryValue > 0 ? $cogs / $inventoryValue : 0.0;
        $dsi = $turnover > 0 ? 365 / $turnover : null;
        $stockoutStmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM stock_movements
             WHERE quantity_after = 0 AND type IN ('SALE','ADJUSTMENT')
               AND location_id IN (" . $marks . ')'
        );
        $stockoutStmt->execute($locations);
        $stockouts = (int)$stockoutStmt->fetchColumn();
        $deadStockStmt = $this->pdo->prepare(
            'SELECT p.sku, p.name, COALESCE(SUM(s.quantity_on_hand), 0) AS on_hand,
                    COALESCE(SUM(s.quantity_on_hand * p.unit_cost), 0) AS value
             FROM products p
             LEFT JOIN inventory_stock s ON s.product_id = p.id AND s.location_id IN (' . $marks . ')
             LEFT JOIN stock_movements m ON m.product_id = p.id AND m.location_id IN (' . $marks . ') AND m.type = "SALE"
                  AND m.created_at >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)
             WHERE p.is_active = 1
             GROUP BY p.id
             HAVING COUNT(m.id) = 0
             ORDER BY value DESC, p.name'
        );
        $deadStockStmt->execute([...$locations, ...$locations]);
        $deadStock = $deadStockStmt->fetchAll();
        $monthly = (new DashboardModel($this->pdo))->revenueCogsByMonth($locations);
        $storage = $this->percentage($_GET['storage_pct'] ?? 2.0);
        $insurance = $this->percentage($_GET['insurance_pct'] ?? 1.0);
        $capital = $this->percentage($_GET['capital_pct'] ?? 8.0);
        $carryingCost = $inventoryValue * ($storage + $insurance + $capital) / 100;
        $this->render('reports', compact(
            'inventoryValue', 'cogs', 'turnover', 'dsi', 'stockouts', 'deadStock',
            'monthly', 'storage', 'insurance', 'capital', 'carryingCost'
        ));
    }

    public function exportJournal(): void
    {
        Auth::requireRole(['admin', 'warehouse_manager'], $this->basePath);
        $from = (string)($_GET['from'] ?? date('Y-m-01'));
        $to = (string)($_GET['to'] ?? date('Y-m-d'));
        if (!$this->validDate($from) || !$this->validDate($to) || $from > $to) {
            http_response_code(422);
            exit('Choose a valid date range.');
        }
        $locations = Auth::locationIds($this->pdo);
        if (!$locations) {
            http_response_code(403);
            exit('No assigned location is available for export.');
        }
        $stmt = $this->pdo->prepare(
            "SELECT so.order_number, DATE(so.shipped_at) AS journal_date,
                    SUM(soi.quantity * soi.unit_price) AS revenue,
                    SUM(soi.quantity * soi.unit_cost) AS cogs
             FROM sales_orders so JOIN sales_order_items soi ON soi.sales_order_id = so.id
             WHERE so.status IN ('Shipped','Delivered') AND so.shipped_at >= ?
               AND so.shipped_at < DATE_ADD(?, INTERVAL 1 DAY)
               AND so.location_id IN (" . implode(',', array_fill(0, count($locations), '?')) . ")
             GROUP BY so.id, so.order_number, DATE(so.shipped_at)
             ORDER BY journal_date, so.order_number"
        );
        $stmt->execute([$from, $to, ...$locations]);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="stockroom-journal-' . $from . '-to-' . $to . '.csv"');
        header('X-Content-Type-Options: nosniff');
        $output = fopen('php://output', 'wb');
        if ($output === false) {
            http_response_code(500);
            exit('Could not generate the journal export.');
        }
        fwrite($output, "\xEF\xBB\xBF");
        fputcsv($output, ['Date', 'Reference', 'Account', 'Debit', 'Credit'], ',', '"', '');
        foreach ($stmt->fetchAll() as $row) {
            $reference = $this->safeCell((string)$row['order_number']);
            fputcsv($output, [$row['journal_date'], $reference, 'Accounts Receivable', $row['revenue'], 0], ',', '"', '');
            fputcsv($output, [$row['journal_date'], $reference, 'Sales Revenue', 0, $row['revenue']], ',', '"', '');
            fputcsv($output, [$row['journal_date'], $reference, 'Cost of Goods Sold', $row['cogs'], 0], ',', '"', '');
            fputcsv($output, [$row['journal_date'], $reference, 'Inventory', 0, $row['cogs']], ',', '"', '');
        }
        fclose($output);
    }

    private function percentage(mixed $value): float
    {
        $number = filter_var($value, FILTER_VALIDATE_FLOAT);
        return $number !== false ? max(0, min(100, (float)$number)) : 0.0;
    }

    private function validDate(string $date): bool
    {
        if (!preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $date)) {
            return false;
        }
        [$year, $month, $day] = array_map('intval', explode('-', $date));
        return checkdate($month, $day, $year);
    }

    private function safeCell(string $value): string
    {
        return preg_match('/\A[\s]*[=+\-@]/u', $value) ? "'" . $value : $value;
    }
}
