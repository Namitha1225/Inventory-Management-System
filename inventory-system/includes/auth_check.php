<?php
require_once __DIR__ . '/../config/db.php';

/** Require a current signed-in user whose database role is in the allowed list. */
function require_role(string ...$allowedRoles): void {
    require_login();
    global $pdo;

    $stmt = $pdo->prepare('SELECT role FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['uid']]);
    $role = $stmt->fetchColumn();

    if (!in_array($role, ['admin', 'staff'], true)) {
        $_SESSION = [];
        header('Location: ' . login_url());
        exit;
    }

    $_SESSION['role'] = $role;
    if (!in_array($role, $allowedRoles, true)) {
        http_response_code(403);
        exit('You do not have permission to access this page.');
    }
}
