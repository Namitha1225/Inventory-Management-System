<?php
declare(strict_types=1);

namespace App\Core;

final class Csrf
{
    public static function token(): string
    {
        return $_SESSION['_csrf'] ??= bin2hex(random_bytes(32));
    }

    public static function verify(?string $token): void
    {
        if (!isset($_SESSION['_csrf']) || !is_string($token) || !hash_equals($_SESSION['_csrf'], $token)) {
            http_response_code(419);
            throw new \RuntimeException('Your session expired. Refresh the page and try again.');
        }
    }
}
