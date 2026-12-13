<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Services\ReorderService;
use RuntimeException;
use Throwable;

final class ReorderController extends Controller
{
    public function index(): void
    {
        $user = Auth::requireRole(['admin', 'warehouse_manager'], $this->basePath);
        $locations = $this->locationsForUser((int)$user['id']);
        $requested = filter_var($_GET['location'] ?? '', FILTER_VALIDATE_INT);
        $locationId = $requested && in_array((int)$requested, array_column($locations, 'id'), true)
            ? (int)$requested
            : null;
        $allowedIds = array_column($locations, 'id');
        $suggestions = (new ReorderService($this->pdo))->suggestions($locationId ?? $allowedIds);
        $this->render('reordering', compact('locations', 'locationId', 'suggestions') + ['csrf' => Csrf::token()]);
    }

    public function autoDraft(): void
    {
        $user = Auth::requireRole(['admin', 'warehouse_manager'], $this->basePath);
        $this->post();
        try {
            $locationId = filter_var($_POST['location_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($locationId && !in_array((int)$locationId, Auth::locationIds($this->pdo), true)) {
                throw new RuntimeException('Location access denied.');
            }
            $allowedIds = Auth::locationIds($this->pdo);
            $suggestions = (new ReorderService($this->pdo))->suggestions($locationId ? (int)$locationId : $allowedIds);
            $count = (new ReorderService($this->pdo))->createDrafts($suggestions, (int)$user['id']);
            $this->flash($count ? $count . ' purchase order draft(s) created or updated.' : 'Existing draft purchase orders were updated.', 'success');
        } catch (Throwable $exception) {
            if (!$exception instanceof RuntimeException) {
                error_log($exception->getMessage());
            }
            $this->flash($exception instanceof RuntimeException ? $exception->getMessage() : 'Could not create purchase order drafts.', 'danger');
        }
        $this->redirect('/reordering');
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
}
