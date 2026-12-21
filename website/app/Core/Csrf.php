<?php
namespace App\Core;

class Csrf
{
    public static function token(): string
    {
        return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    }

    public static function check(): void
    {
        // An upload over post_max_size arrives with an empty $_POST.
        if (!$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 && str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'multipart')) {
            throw new UserError('The upload is too large for this server. The limit is ' . ini_get('post_max_size') . '.');
        }
        $sent = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!is_string($sent) || !hash_equals(self::token(), $sent)) {
            throw new UserError('Your session expired. Please try again.');
        }
    }
}
