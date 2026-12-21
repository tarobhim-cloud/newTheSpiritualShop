<?php
namespace App\Services;

use App\Core\{Crypto, DB};

class Settings
{
    private static ?array $all = null;
    /** Stored encrypted and never printed back into a form. */
    public const SECRET = ['smtp_pass', 'whatsapp_token', 'cron_token', 'supabase_key'];

    public static function get(string $k, string $d = ''): string
    {
        self::$all ??= DB::pairs('SELECT setting_key, setting_value FROM website_settings');
        $v = self::$all[$k] ?? null;
        if ($v === null || $v === '') { return $d; }
        return in_array($k, self::SECRET, true) ? Crypto::decrypt($v) : (string)$v;
    }

    public static function set(string $k, string $v): void
    {
        if (in_array($k, self::SECRET, true)) { $v = Crypto::encrypt($v); }
        DB::run('INSERT INTO website_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)', [$k, $v]);
        self::$all = null;
    }
}
