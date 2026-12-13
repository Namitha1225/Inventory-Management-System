<?php
declare(strict_types=1);

namespace App\Core;

use PDO;

abstract class Controller
{
    public function __construct(
        protected PDO $pdo,
        protected View $view,
        protected string $basePath
    ) {
    }

    protected function render(string $template, array $data = []): void
    {
        $data['basePath'] = $this->basePath;
        $data['currentUser'] = Auth::user();
        $data['flash'] = $_SESSION['_flash'] ?? null;
        unset($_SESSION['_flash']);
        $this->view->render($template, $data);
    }

    protected function redirect(string $path): never
    {
        header('Location: ' . $this->basePath . $path);
        exit;
    }

    protected function flash(string $message, string $type = 'success'): void
    {
        $_SESSION['_flash'] = ['message' => $message, 'type' => $type];
    }

    protected function post(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit('Method not allowed.');
        }
        Csrf::verify($_POST['_csrf'] ?? null);
    }
}
