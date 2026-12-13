<?php
declare(strict_types=1);

use App\Controllers\ActivityController;
use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Controllers\IntegrationsController;
use App\Controllers\ProductController;
use App\Controllers\ReportsController;
use App\Controllers\ReorderController;
use App\Controllers\StockSyncController;
use App\Controllers\UserController;
use App\Controllers\WarehouseController;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Router;
use App\Core\View;

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function money_inr(mixed $value): string
{
    $formatted = number_format((float)$value, 2, '.', '');
    $negative = str_starts_with($formatted, '-');
    $formatted = ltrim($formatted, '-');
    [$whole, $fraction] = explode('.', $formatted, 2);

    $lastThree = substr($whole, -3);
    $prefix = substr($whole, 0, -3);
    $groups = [$lastThree];
    while (strlen($prefix) > 2) {
        array_unshift($groups, substr($prefix, -2));
        $prefix = substr($prefix, 0, -2);
    }
    if ($prefix !== '') {
        array_unshift($groups, $prefix);
    }

    return ($negative ? '-' : '') . '₹' . implode(',', $groups) . '.' . $fraction;
}

$config = require dirname(__DIR__) . '/config/config.php';
$config['app_key'] = (string)$config['app_key'];
$basePath = $config['base_path'] ?: rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? ''))), '/');
$config['base_path'] = $basePath;

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $file = dirname(__DIR__) . '/app/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

set_exception_handler(static function (Throwable $exception): void {
    error_log((string)$exception);
    if (!headers_sent()) {
        http_response_code($exception->getMessage() === 'Your session expired. Refresh the page and try again.' ? 419 : 500);
        header('Content-Type: text/plain; charset=utf-8');
    }
    echo http_response_code() === 419
        ? 'Your session expired. Refresh the page and try again.'
        : 'An unexpected error occurred. Check the application log.';
});

Auth::start($config);
$pdo = Database::connect($config);
Auth::refresh($pdo);
$view = new View(dirname(__DIR__) . '/app/Views', $basePath);
$router = new Router();
$route = static function (string $method, string $pattern, callable $handler) use ($router): void {
    $router->add($method, $pattern, $handler);
};
$make = static fn (string $class) => new $class($pdo, $view, $basePath);

$route('GET', '~^/$~', fn () => $make(DashboardController::class)->index());
$route('GET', '~^/login$~', fn () => $make(AuthController::class)->showLogin());
$route('POST', '~^/login$~', fn () => $make(AuthController::class)->login());
$route('POST', '~^/register$~', fn () => $make(AuthController::class)->register());
$route('POST', '~^/logout$~', fn () => $make(AuthController::class)->logout());
$route('GET', '~^/products$~', fn () => $make(ProductController::class)->index());
$route('POST', '~^/products/create$~', fn () => $make(ProductController::class)->store());
$route('POST', '~^/products/([1-9][0-9]*)$~', fn ($id) => $make(ProductController::class)->update($id));
$route('POST', '~^/products/([1-9][0-9]*)/archive$~', fn ($id) => $make(ProductController::class)->archive($id));
$route('GET', '~^/activity$~', fn () => $make(ActivityController::class)->index());
$route('GET', '~^/receiving$~', fn () => $make(WarehouseController::class)->receiving());
$route('POST', '~^/receiving/([1-9][0-9]*)/receive$~', fn ($id) => $make(WarehouseController::class)->receive());
$route('POST', '~^/purchase-orders/([1-9][0-9]*)/place$~', fn ($id) => $make(WarehouseController::class)->placePurchaseOrder($id));
$route('GET', '~^/orders$~', fn () => $make(WarehouseController::class)->orders());
$route('POST', '~^/orders/create$~', fn () => $make(WarehouseController::class)->createOrder());
$route('POST', '~^/orders/([1-9][0-9]*)/scan$~', fn ($id) => $make(WarehouseController::class)->scanPick($id));
$route('POST', '~^/orders/([1-9][0-9]*)/(confirm|pick|pack|ship)$~', fn ($id, $action) => $make(WarehouseController::class)->orderAction($id, $action));
$route('GET', '~^/transfers$~', fn () => $make(WarehouseController::class)->transfers());
$route('POST', '~^/transfers/create$~', fn () => $make(WarehouseController::class)->createTransfer());
$route('POST', '~^/transfers/([1-9][0-9]*)/(dispatch|receive)$~', fn ($id, $action) => $make(WarehouseController::class)->transferAction($id, $action));
$route('GET', '~^/returns$~', fn () => $make(WarehouseController::class)->returns());
$route('POST', '~^/returns/process$~', fn () => $make(WarehouseController::class)->processReturn());
$route('POST', '~^/stock/adjust$~', fn () => $make(WarehouseController::class)->adjustStock());
$route('GET', '~^/reordering$~', fn () => $make(ReorderController::class)->index());
$route('POST', '~^/reordering/auto-draft$~', fn () => $make(ReorderController::class)->autoDraft());
$route('GET', '~^/reports$~', fn () => $make(ReportsController::class)->index());
$route('GET', '~^/reports/export$~', fn () => $make(ReportsController::class)->exportJournal());
$route('GET', '~^/integrations$~', fn () => $make(IntegrationsController::class)->index());
$route('POST', '~^/integrations/api-keys$~', fn () => $make(IntegrationsController::class)->createApiKey());
$route('POST', '~^/integrations/api-keys/([1-9][0-9]*)/revoke$~', fn ($id) => $make(IntegrationsController::class)->revokeApiKey($id));
$route('POST', '~^/integrations/webhooks$~', fn () => $make(IntegrationsController::class)->createWebhook($config));
$route('POST', '~^/integrations/webhooks/([1-9][0-9]*)/toggle$~', fn ($id) => $make(IntegrationsController::class)->toggleWebhook($id));
$route('GET', '~^/users$~', fn () => $make(UserController::class)->index());
$route('POST', '~^/users/create$~', fn () => $make(UserController::class)->create());
$route('POST', '~^/users/([1-9][0-9]*)/role$~', fn ($id) => $make(UserController::class)->updateRole($id));
$route('POST', '~^/users/([1-9][0-9]*)/toggle$~', fn ($id) => $make(UserController::class)->toggle($id));
$route('GET', '~^/account/password$~', fn () => $make(UserController::class)->passwordForm());
$route('POST', '~^/account/password$~', fn () => $make(UserController::class)->changePassword());
$api = new StockSyncController($pdo);
$route('GET', '~^/api/v1/stock-sync$~', fn () => $api->handle());
$route('POST', '~^/api/v1/stock-sync$~', fn () => $api->handle());

$requestUri = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
if ($basePath !== '' && str_starts_with($requestUri, $basePath)) {
    $requestUri = substr($requestUri, strlen($basePath)) ?: '/';
}
$router->dispatch((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'), rtrim($requestUri, '/') ?: '/');
