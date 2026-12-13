<?php
declare(strict_types=1);

namespace App\Core;

use PDO;

final class Auth
{
    private static ?array $currentUser = null;

    public static function start(array $config): void
    {
        session_name($config['session_name']);
        session_set_cookie_params([
            'httponly' => true,
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'samesite' => 'Lax',
            'path' => '/',
        ]);
        ini_set('session.use_strict_mode', '1');
        session_start();

        if (!empty($_SESSION['user_id']) &&
            time() - (int)($_SESSION['last_activity'] ?? 0) > (int)$config['session_timeout']) {
            self::logout();
        }
        if (!empty($_SESSION['user_id'])) {
            $_SESSION['last_activity'] = time();
        }
    }

    public static function attempt(PDO $pdo, string $identity, string $password): bool
    {
        $statement = $pdo->prepare(
            'SELECT u.id, u.username, u.email, u.password_hash, r.name AS role
             FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.is_active = 1 AND (u.username = ? OR u.email = ?)
             LIMIT 1'
        );
        $statement->execute([$identity, $identity]);
        $user = $statement->fetch();
        $hash = $user['password_hash'] ?? '$2y$10$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ01234';
        $validPassword = password_verify($password, $hash);
        if (!$user || !$validPassword) {
            return false;
        }

        session_regenerate_id(true);
        $_SESSION = [
            'user_id' => (int)$user['id'],
            'username' => $user['username'],
            'role' => $user['role'],
            'last_activity' => time(),
        ];
        self::$currentUser = $_SESSION;
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        }
        $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$user['id']]);
        return true;
    }

    public static function user(): ?array
    {
        if (empty($_SESSION['user_id'])) {
            return null;
        }
        return self::$currentUser ??= [
            'id' => (int)$_SESSION['user_id'],
            'username' => (string)$_SESSION['username'],
            'role' => (string)$_SESSION['role'],
        ];
    }

    public static function refresh(PDO $pdo): ?array
    {
        if (empty($_SESSION['user_id'])) {
            return null;
        }
        $stmt = $pdo->prepare(
            'SELECT u.id, u.username, u.email, r.name AS role
             FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.id = ? AND u.is_active = 1'
        );
        $stmt->execute([(int)$_SESSION['user_id']]);
        $user = $stmt->fetch();
        if (!$user) {
            self::logout();
            return null;
        }
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role'];
        self::$currentUser = [
            'id' => (int)$user['id'],
            'username' => $user['username'],
            'role' => $user['role'],
        ];
        return self::$currentUser;
    }

    public static function locationIds(PDO $pdo): array
    {
        $user = self::user();
        if ($user === null) {
            return [];
        }
        $stmt = $pdo->prepare('SELECT location_id FROM user_locations WHERE user_id = ? ORDER BY is_default DESC, location_id');
        $stmt->execute([$user['id']]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    public static function requireUser(string $basePath = ''): array
    {
        $user = self::user();
        if ($user === null) {
            header('Location: ' . $basePath . '/login');
            exit;
        }
        return $user;
    }

    public static function requireRole(array $roles, string $basePath = ''): array
    {
        $user = self::requireUser($basePath);
        if (!in_array($user['role'], $roles, true)) {
            http_response_code(403);
            exit('You do not have permission to access this page.');
        }
        return $user;
    }

    public static function can(PDO $pdo, string $permission): bool
    {
        $user = self::user();
        if ($user === null) {
            return false;
        }
        $statement = $pdo->prepare(
            'SELECT 1 FROM users u
             JOIN role_permissions rp ON rp.role_id = u.role_id
             JOIN permissions p ON p.id = rp.permission_id
             WHERE u.id = ? AND u.is_active = 1 AND p.name = ?'
        );
        $statement->execute([$user['id'], $permission]);
        return (bool)$statement->fetchColumn();
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $cookie = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $cookie['path'], '', $cookie['secure'], $cookie['httponly']);
        }
        session_destroy();
        self::$currentUser = null;
    }
}
