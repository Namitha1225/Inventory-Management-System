<?php
require __DIR__ . '/../includes/auth_check.php';
require_role('admin');
require_post();

$id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);
$role = (string)($_POST['role'] ?? '');
if (!$id || !in_array($role, ['admin', 'staff'], true)) {
    redirect('Choose a valid user and role.', 'error');
}
if ((int)$id === (int)$_SESSION['uid']) {
    redirect('You cannot change your own role.', 'error');
}

$stmt = $pdo->prepare('UPDATE users SET role = ? WHERE id = ?');
$stmt->execute([$role, $id]);
redirect($stmt->rowCount() ? 'User role updated.' : 'User not found or role unchanged.', $stmt->rowCount() ? 'success' : 'error');
