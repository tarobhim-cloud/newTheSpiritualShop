<?php
namespace App\Core;

use App\Services\{Cron, Notify};

class App
{
    public static string $path = '/';
    public static string $nonce = '';

    public static function run(): void
    {
        self::$nonce = bin2hex(random_bytes(12));
        self::headers();
        Session::start();
        // Runs after redirects too, which end the script early.
        register_shutdown_function([self::class, 'afterResponse']);
        $path = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
        $base = base_path();
        if ($base !== '' && str_starts_with($path, $base)) { $path = substr($path, strlen($base)); }
        $path = preg_replace('~^/index\.php~', '', $path);
        self::$path = '/' . trim($path, '/');

        try {
            self::dispatch();
        } catch (HttpError $e) {
            self::error($e->getCode() ?: 404, $e->getMessage());
        } catch (UserError $e) { // a message meant for the visitor
            if (is_ajax()) { json(['ok' => false, 'error' => $e->getMessage()], 422); }
            flash('error', $e->getMessage());
            Session::keepInput();
            back();
        } catch (\Throwable $e) {
            log_line('app', get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            if (!empty($GLOBALS['config']['debug'])) { http_response_code(500); echo '<pre>' . e((string)$e) . '</pre>'; return; }
            self::error(500, 'Something went wrong on our side. Please try again in a moment.');
        }
    }

    private static function dispatch(): void
    {
        $method = $_SERVER['REQUEST_METHOD'] === 'HEAD' ? 'GET' : $_SERVER['REQUEST_METHOD'];
        foreach (require ROOT . '/app/routes.php' as [$verb, $pattern, $handler, $role]) {
            if ($verb !== $method) { continue; }
            $re = '~^' . preg_replace('~\{(\w+)\}~', '(?P<$1>[^/]+)', $pattern) . '$~u';
            if (!preg_match($re, self::$path, $m)) { continue; }
            if ($role !== null && $role !== 'webhook') { Auth::require($role); }
            if ($method === 'POST' && $role !== 'webhook') { Csrf::check(); }
            $args = array_values(array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY));
            [$class, $fn] = explode('@', $handler);
            $class = 'App\\Controllers\\' . $class;
            (new $class())->$fn(...$args);
            return;
        }
        throw new HttpError('We could not find that page.', 404);
    }

    public static function error(int $code, string $message): void
    {
        http_response_code($code);
        if (is_ajax()) { json(['ok' => false, 'error' => $message], $code); }
        try {
            view('site/error', ['code' => $code, 'message' => $message, 'title' => 'Page not available', 'noindex' => true]);
        } catch (\Throwable $e) {
            echo '<h1>' . $code . '</h1><p>' . e($message) . '</p>';
        }
    }

    private static function headers(): void
    {
        $n = self::$nonce;
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-$n' https://sdk.cashfree.com https://checkout.razorpay.com; style-src 'self' 'unsafe-inline'; img-src 'self' data: https:; font-src 'self' data:; connect-src 'self' https:; frame-src https:; form-action 'self' https:; base-uri 'self'; object-src 'none'; frame-ancestors 'self'");
        header_remove('X-Powered-By');
    }

    /** Sends queued mail and does light housekeeping once the visitor has the page. */
    public static function afterResponse(): void
    {
        session_write_close();
        if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); }
        elseif (function_exists('litespeed_finish_request')) { litespeed_finish_request(); }
        elseif (!Notify::$queued && !\App\Services\Supabase::$queued) { return; }
        try { \App\Services\Supabase::flush(5); Notify::flush(5); Cron::maybe(); } catch (\Throwable $e) { log_line('app', 'After response: ' . $e->getMessage()); }
    }
}
