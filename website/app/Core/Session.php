<?php
namespace App\Core;

class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) { return; }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', '28800');
        session_name('tss_session');
        session_set_cookie_params(['lifetime' => 0, 'path' => base_path() . '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
        session_start();
        if (isset($_SESSION['seen']) && time() - $_SESSION['seen'] > 28800) { $_SESSION = []; session_regenerate_id(true); }
        $_SESSION['seen'] = time();
        // Input kept for one redirect so a failed form comes back filled in.
        $GLOBALS['old_input'] = $_SESSION['old'] ?? [];
        if ($_SERVER['REQUEST_METHOD'] === 'GET' && !is_ajax()) { unset($_SESSION['old']); }
    }

    public static function keepInput(): void
    {
        $in = $_POST;
        foreach (array_keys($in) as $k) {
            if (preg_match('/pass|secret|token|_csrf|bank|account/i', (string)$k)) { unset($in[$k]); }
        }
        $_SESSION['old'] = $in;
    }
}
