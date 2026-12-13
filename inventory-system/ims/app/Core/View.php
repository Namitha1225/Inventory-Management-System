<?php
declare(strict_types=1);

namespace App\Core;

final class View
{
    public function __construct(private string $root, private string $basePath)
    {
    }

    public function render(string $template, array $data = [], bool $layout = true): void
    {
        $file = $this->root . '/' . $template . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException('View not found.');
        }
        extract($data, EXTR_SKIP);
        ob_start();
        require $file;
        $content = ob_get_clean();
        if ($layout) {
            require $this->root . '/layout.php';
        } else {
            echo $content;
        }
    }
}
