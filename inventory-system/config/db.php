<?php
declare(strict_types=1);

// ---- Edit these for your environment ----
const DB_HOST = '127.0.0.1';
const DB_NAME = 'inventory_db';
const DB_USER = 'root';
const DB_PASS = '';
const LOW_STOCK_LIMIT = 10;      // Default reorder level for new products
const CURRENCY_SYMBOL = '$';     // e.g. '₹', '€', '£'
const CURRENCY_DECIMALS = 2;
const SESSION_TIMEOUT = 1800;    // seconds of inactivity before sign-out

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_start();

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit('Database connection failed. Check config/db.php.');
}

function e(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

function csrf_token(): string {
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}
function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}
function back_field(): string {
    parse_str($_SERVER['QUERY_STRING'] ?? '', $q);
    return '<input type="hidden" name="back" value="' . e(http_build_query($q)) . '">';
}

/** Validates POST + CSRF for every action handler. */
function require_post(): void {
    require_login();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST'
        || !hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(403);
        exit('Invalid request.');
    }
}

function redirect(string $msg, string $type = 'success'): never {
    $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
    parse_str((string)($_POST['back'] ?? ''), $q);
    $qs = http_build_query($q);
    $dashboard = ($_SESSION['role'] ?? '') === 'staff' ? '../staff_dashboard.php' : '../admin_dashboard.php';
    header('Location: ' . $dashboard . ($qs ? '?' . $qs : ''));
    exit;
}

/** Shared validation for add/edit. Returns [data, error]. */
function product_input(): array {
    $d = [
        'sku'      => strtoupper(trim($_POST['sku'] ?? '')),
        'name'     => trim($_POST['name'] ?? ''),
        'category' => trim($_POST['category'] ?? ''),
        'supplier' => trim($_POST['supplier'] ?? ''),
        'quantity' => filter_var($_POST['quantity'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]),
        'reorder_level' => filter_var($_POST['reorder_level'] ?? LOW_STOCK_LIMIT, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]),
        'price'    => filter_var($_POST['unit_price'] ?? '', FILTER_VALIDATE_FLOAT),
    ];
    if ($d['sku'] === '' || $d['name'] === '' || $d['category'] === '' || $d['supplier'] === '')
        return [$d, 'SKU, name, category and supplier are required.'];
    if (mb_strlen($d['sku']) > 40 || mb_strlen($d['name']) > 150 || mb_strlen($d['category']) > 80 || mb_strlen($d['supplier']) > 120)
        return [$d, 'One of the fields is too long.'];
    if ($d['quantity'] === false || $d['quantity'] < 0)
        return [$d, 'Quantity must be a whole number of 0 or more.'];
    if ($d['reorder_level'] === false || $d['reorder_level'] < 0)
        return [$d, 'Reorder level must be a whole number of 0 or more.'];
    if ($d['price'] === false || $d['price'] < 0 || $d['price'] > 99999999)
        return [$d, 'Unit price must be a number of 0 or more.'];
    return [$d, null];
}

function money(float $v): string {
    return CURRENCY_SYMBOL . number_format($v, CURRENCY_DECIMALS);
}

function login_url(): string {
    $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
    if (str_ends_with($base, '/actions')) $base = substr($base, 0, -8);
    return $base . '/login.php';
}

/** Redirects to the login page unless a valid, non-expired session exists. */
function require_login(): void {
    $ok = !empty($_SESSION['uid'])
        && (time() - ($_SESSION['last'] ?? 0)) < SESSION_TIMEOUT;
    if (!$ok) {
        $_SESSION = [];
        header('Location: ' . login_url());
        exit;
    }
    $_SESSION['last'] = time();
}
