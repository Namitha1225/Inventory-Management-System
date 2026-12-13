<?php
require __DIR__ . '/../includes/auth_check.php';
require_role('admin');
require_post();

$username = trim((string)($_POST['username'] ?? ''));
$email = trim((string)($_POST['email'] ?? ''));
$password = (string)($_POST['password'] ?? '');
$confirmation = (string)($_POST['confirm_password'] ?? '');
$role = (string)($_POST['role'] ?? 'staff');

if (!preg_match('/\A[A-Za-z0-9._-]{3,60}\z/', $username)) {
    redirect('Username must be 3-60 characters and use only letters, numbers, dots, underscores or hyphens.', 'error');
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
    redirect('Enter a valid email address.', 'error');
}
if (strlen($password) < 10 || strlen($password) > 72) {
    redirect('Password must be between 10 and 72 characters.', 'error');
}
if (!hash_equals($password, $confirmation)) {
    redirect('Passwords do not match.', 'error');
}
if (!in_array($role, ['admin', 'staff'], true)) {
    redirect('Choose a valid user role.', 'error');
}

try {
    $pdo->prepare('INSERT INTO users (username, email, password_hash, role) VALUES (?, ?, ?, ?)')
        ->execute([$username, $email, password_hash($password, PASSWORD_DEFAULT), $role]);
    redirect('Created ' . $role . ' account ' . $username . '.');
} catch (PDOException $ex) {
    if ($ex->getCode() === '23000') {
        redirect('That username or email address is already in use.', 'error');
    }
    error_log($ex->getMessage());
    redirect('Could not create the user.', 'error');
}
