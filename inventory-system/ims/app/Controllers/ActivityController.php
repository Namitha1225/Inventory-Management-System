<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;

final class ActivityController extends Controller
{
    public function index(): void
    {
        $user = Auth::requireUser($this->basePath);
        $locations = Auth::locationIds($this->pdo);
        $params = $locations;
        if (!$locations) {
            $this->render('activity', ['movements' => [], 'locations' => [], 'filters' => []]);
            return;
        }
        $where = 'm.location_id IN (' . implode(',', array_fill(0, count($locations), '?')) . ')';
        $filters = [
            'product' => trim((string)($_GET['product'] ?? '')),
            'user' => trim((string)($_GET['user'] ?? '')),
            'from' => trim((string)($_GET['from'] ?? '')),
            'to' => trim((string)($_GET['to'] ?? '')),
        ];
        if ($filters['product'] !== '') {
            $where .= ' AND (p.sku LIKE ? OR p.name LIKE ?)';
            array_push($params, '%' . $filters['product'] . '%', '%' . $filters['product'] . '%');
        }
        if ($filters['user'] !== '') {
            $where .= ' AND u.username = ?';
            $params[] = $filters['user'];
        }
        foreach (['from' => '>=', 'to' => '<='] as $key => $operator) {
            if ($this->validDate($filters[$key])) {
                $where .= ' AND DATE(m.created_at) ' . $operator . ' ?';
                $params[] = $filters[$key];
            }
        }
        $stmt = $this->pdo->prepare(
            'SELECT m.type, m.quantity_change, m.quantity_before, m.quantity_after, m.note, m.created_at,
                    p.name AS product, p.sku, l.name AS location, u.username
             FROM stock_movements m
             JOIN products p ON p.id = m.product_id
             JOIN locations l ON l.id = m.location_id
             LEFT JOIN users u ON u.id = m.user_id
             WHERE ' . $where . ' ORDER BY m.id DESC LIMIT 500'
        );
        $stmt->execute($params);
        $this->render('activity', [
            'movements' => $stmt->fetchAll(),
            'locations' => $locations,
            'filters' => $filters,
            'currentUser' => $user,
        ]);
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
