<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Models\DashboardModel;
use PDO;

final class DashboardController extends Controller
{
    public function index(): void
    {
        $user = Auth::requireUser($this->basePath);
        $locations = $this->locationsForUser((int)$user['id']);
        $requested = filter_var($_GET['location'] ?? '', FILTER_VALIDATE_INT);
        $locationId = $requested && in_array((int)$requested, array_column($locations, 'id'), true)
            ? (int)$requested
            : (int)($locations[0]['id'] ?? 0);

        $model = new DashboardModel($this->pdo);
        $metrics = $model->metrics($locationId);
        $lowStock = $model->lowStock($locationId);
        $expiring = $model->expiringBatches($locationId);
        $revenue = $user['role'] === 'store_clerk' || $locationId < 1 ? [] : $model->revenueCogsByMonth([$locationId]);
        $stmt = $this->pdo->prepare(
            'SELECT m.type, m.quantity_change, m.note, m.created_at,
                    p.name AS product, p.sku, l.name AS location, u.username
             FROM stock_movements m
             JOIN products p ON p.id = m.product_id
             JOIN locations l ON l.id = m.location_id
             LEFT JOIN users u ON u.id = m.user_id
             WHERE m.location_id = ?
             ORDER BY m.id DESC LIMIT 10'
        );
        $stmt->execute([$locationId]);
        $activity = $stmt->fetchAll();

        $this->render('dashboard', compact('metrics', 'locations', 'locationId', 'lowStock', 'expiring', 'revenue', 'activity'));
    }

    private function locationsForUser(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT l.id, l.name, l.type FROM locations l
             JOIN user_locations ul ON ul.location_id = l.id
             WHERE ul.user_id = ? AND l.is_active = 1
             ORDER BY ul.is_default DESC, l.name'
        );
        $stmt->execute([$userId]);
        return array_map(static function (array $location): array {
            $location['id'] = (int)$location['id'];
            return $location;
        }, $stmt->fetchAll());
    }
}
