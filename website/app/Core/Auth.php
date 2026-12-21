<?php
namespace App\Core;

use App\Services\Cart;

class Auth
{
    public const ROLES = ['admin' => 1, 'customer' => 2, 'pandit' => 3];
    private static ?array $user = null;
    private static bool $loaded = false;

    /** The signed-in user, re-read from the database on every request. */
    public static function user(): ?array
    {
        if (!self::$loaded) {
            self::$loaded = true;
            if (!empty($_SESSION['uid'])) {
                $u = DB::row('SELECT u.*, r.name AS role FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?', [(int)$_SESSION['uid']]);
                if ($u && $u['status'] === 'active' && (int)$u['session_version'] === (int)($_SESSION['uver'] ?? 0)) {
                    self::$user = $u;
                } else {
                    unset($_SESSION['uid'], $_SESSION['uver']);
                }
            }
        }
        return self::$user;
    }

    public static function id(): int { return (int)(self::user()['id'] ?? 0); }
    public static function is(string $role): bool { return (self::user()['role'] ?? '') === $role; }

    public static function loginPath(string $role): string
    {
        return ['admin' => 'admin/login', 'pandit' => 'pandit/login'][$role] ?? 'login';
    }

    public static function home(string $role): string
    {
        return ['admin' => 'admin', 'pandit' => 'pandit'][$role] ?? 'account';
    }

    public static function require(string $role): void
    {
        $u = self::user();
        if (!$u) {
            if (is_ajax()) { json(['ok' => false, 'login' => url(self::loginPath($role)), 'error' => 'Please log in first.'], 401); }
            if ($_SERVER['REQUEST_METHOD'] === 'GET') { $_SESSION['intended'] = ltrim(App::$path, '/') . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''); }
            flash('info', 'Please log in to continue.');
            redirect(self::loginPath($role));
        }
        if ($u['role'] !== $role) { throw new HttpError('This area is not available for your account.', 403); }
    }

    public static function attempt(string $email, string $password, string $role): array
    {
        $email = mb_strtolower(trim($email));
        $keys = ['login-ip:' . client_ip() => 25, 'login:' . $email . client_ip() => 6];
        foreach ($keys as $k => $max) {
            if (RateLimit::count($k, 900) >= $max) { throw new UserError('Too many attempts. Please wait 15 minutes and try again.'); }
        }
        $u = DB::row('SELECT * FROM users WHERE email = ? AND role_id = ?', [$email, self::ROLES[$role]]);
        // Verify against a dummy hash too, so timing does not reveal which emails exist.
        $ok = password_verify($password, $u['password_hash'] ?? '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG');
        if (!$u || !$ok) {
            foreach ($keys as $k => $_) { RateLimit::hit($k); }
            throw new UserError('That email and password do not match.');
        }
        if ($u['status'] !== 'active') { throw new UserError('This account is not active. Please contact us for help.'); }
        if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
            DB::update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT)], 'id = ?', [$u['id']]);
        }
        self::login($u);
        return $u;
    }

    public static function login(array $u): void
    {
        session_regenerate_id(true);
        unset($_SESSION['csrf']);
        $_SESSION['uid'] = (int)$u['id'];
        $_SESSION['uver'] = (int)$u['session_version'];
        self::$loaded = false;
        self::$user = null;
        DB::update('users', ['last_login_at' => now()], 'id = ?', [$u['id']]);
        if ((int)$u['role_id'] === self::ROLES['customer']) { Cart::mergeOnLogin((int)$u['id']); }
        if ((int)$u['role_id'] === self::ROLES['admin']) { audit('login'); }
    }

    public static function logout(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
        self::$user = null;
    }

    public static function setPassword(int $userId, string $password): void
    {
        self::checkPassword($password);
        DB::run('UPDATE users SET password_hash = ?, session_version = session_version + 1 WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $userId]);
        if ((int)($_SESSION['uid'] ?? 0) === $userId) { $_SESSION['uver'] = (int)DB::val('SELECT session_version FROM users WHERE id = ?', [$userId]); }
    }

    public static function checkPassword(string $p): void
    {
        if (strlen($p) < 8 || !preg_match('/[A-Za-z]/', $p) || !preg_match('/\d/', $p)) {
            throw new UserError('Use a password of at least 8 characters with letters and numbers.');
        }
        if (strlen($p) > 72) { throw new UserError('Please use a password of 72 characters or fewer.'); }
    }

    /** Creates a one-time link for a password reset or account activation. */
    public static function resetLink(int $userId, int $hours): string
    {
        $token = bin2hex(random_bytes(32));
        DB::update('password_resets', ['used_at' => now()], 'user_id = ? AND used_at IS NULL', [$userId]);
        DB::insert('password_resets', ['user_id' => $userId, 'token_hash' => hash('sha256', $token), 'expires_at' => date('Y-m-d H:i:s', time() + $hours * 3600)]);
        return abs_url('reset-password/' . $token);
    }
}
