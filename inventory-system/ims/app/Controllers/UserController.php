<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use RuntimeException;
use Throwable;

final class UserController extends Controller
{
    public function passwordForm(): void
    {
        Auth::requireUser($this->basePath);
        $this->render('change_password', ['csrf' => Csrf::token()]);
    }

    public function changePassword(): void
    {
        $user = Auth::requireUser($this->basePath);
        $this->post();
        $current = (string)($_POST['current_password'] ?? '');
        $password = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');
        $stmt = $this->pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
        $stmt->execute([(int)$user['id']]);
        $hash = $stmt->fetchColumn();
        if (!is_string($hash) || !password_verify($current, $hash) || strlen($password) < 12 ||
            strlen($password) > 255 || !hash_equals($password, $confirm)) {
            $this->flash('Check your current password and use matching new passwords of at least 12 characters.', 'danger');
            $this->redirect('/account/password');
        }
        $this->pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), (int)$user['id']]);
        session_regenerate_id(true);
        $this->flash('Password changed successfully.', 'success');
        $this->redirect('/account/password');
    }

    public function index(): void
    {
        Auth::requireRole(['admin'], $this->basePath);
        $users = $this->pdo->query(
            'SELECT u.id, u.username, u.email, u.is_active, u.created_at, r.name AS role,
                    GROUP_CONCAT(l.name ORDER BY l.name SEPARATOR ", ") AS locations
             FROM users u JOIN roles r ON r.id = u.role_id
             LEFT JOIN user_locations ul ON ul.user_id = u.id
             LEFT JOIN locations l ON l.id = ul.location_id
             GROUP BY u.id, r.name ORDER BY u.created_at DESC'
        )->fetchAll();
        $roles = $this->pdo->query('SELECT name, label FROM roles ORDER BY id')->fetchAll();
        $locations = $this->pdo->query('SELECT id, name FROM locations WHERE is_active = 1 ORDER BY name')->fetchAll();
        $this->render('users', compact('users', 'roles', 'locations') + ['csrf' => Csrf::token()]);
    }

    public function create(): void
    {
        Auth::requireRole(['admin'], $this->basePath);
        $this->post();
        try {
            $username = trim((string)($_POST['username'] ?? ''));
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $password = (string)($_POST['password'] ?? '');
            $confirmation = (string)($_POST['confirm_password'] ?? '');
            $role = (string)($_POST['role'] ?? '');
            $locationIds = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['location_ids'] ?? [])))));
            if (!preg_match('/\A[A-Za-z0-9._-]{3,60}\z/', $username) ||
                !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254 ||
                strlen($password) < 12 || strlen($password) > 255 || !hash_equals($password, $confirmation) ||
                !in_array($role, ['admin', 'warehouse_manager', 'store_clerk'], true) ||
                !$locationIds) {
                throw new RuntimeException('Enter a valid user, matching passwords of at least 12 characters, role, and at least one location.');
            }
            $roleStmt = $this->pdo->prepare('SELECT id FROM roles WHERE name = ?');
            $roleStmt->execute([$role]);
            $roleId = $roleStmt->fetchColumn();
            $this->pdo->beginTransaction();
            $this->pdo->prepare(
                'INSERT INTO users (role_id, username, email, password_hash) VALUES (?, ?, ?, ?)'
            )->execute([$roleId, $username, $email, password_hash($password, PASSWORD_DEFAULT)]);
            $userId = (int)$this->pdo->lastInsertId();
            $locationCheck = $this->pdo->prepare('SELECT COUNT(*) FROM locations WHERE is_active = 1 AND id IN (' . implode(',', array_fill(0, count($locationIds), '?')) . ')');
            $locationCheck->execute($locationIds);
            if ((int)$locationCheck->fetchColumn() !== count($locationIds)) {
                throw new RuntimeException('One or more selected locations are not active.');
            }
            $assign = $this->pdo->prepare('INSERT INTO user_locations (user_id, location_id, is_default) VALUES (?, ?, ?)');
            foreach ($locationIds as $index => $locationId) {
                $assign->execute([$userId, $locationId, $index === 0 ? 1 : 0]);
            }
            $this->pdo->commit();
            $this->flash('User account created.', 'success');
        } catch (PDOException $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log($exception->getMessage());
            $this->flash(
                $exception->getCode() === '23000' ? 'Username or email is already in use.' : 'Could not create user.',
                'danger'
            );
        } catch (RuntimeException $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->flash($exception->getMessage(), 'danger');
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log($exception->getMessage());
            $this->flash('Could not create user.', 'danger');
        }
        $this->redirect('/users');
    }

    public function toggle(string $id): void
    {
        Auth::requireRole(['admin'], $this->basePath);
        $this->post();
        $userId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$userId || (int)Auth::user()['id'] === (int)$userId) {
            $this->flash('You cannot deactivate your own account.', 'danger');
            $this->redirect('/users');
        }
        $stmt = $this->pdo->prepare('UPDATE users SET is_active = 1 - is_active WHERE id = ?');
        $stmt->execute([$userId]);
        $this->flash($stmt->rowCount() ? 'User status updated.' : 'User not found.', 'success');
        $this->redirect('/users');
    }

    public function updateRole(string $id): void
    {
        $currentUser = Auth::requireRole(['admin'], $this->basePath);
        $this->post();
        $userId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $role = (string)($_POST['role'] ?? '');
        if (!$userId || (int)$currentUser['id'] === (int)$userId) {
            $this->flash('You cannot change your own administrator role.', 'danger');
            $this->redirect('/users');
        }
        if (!in_array($role, ['admin', 'warehouse_manager', 'store_clerk'], true)) {
            $this->flash('Select a valid role.', 'danger');
            $this->redirect('/users');
        }
        $stmt = $this->pdo->prepare(
            'UPDATE users SET role_id = (SELECT id FROM roles WHERE name = ?) WHERE id = ?'
        );
        $stmt->execute([$role, $userId]);
        $this->flash($stmt->rowCount() ? 'User role updated.' : 'Role is unchanged or user was not found.', 'success');
        $this->redirect('/users');
    }
}
