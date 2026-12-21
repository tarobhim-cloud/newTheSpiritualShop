<?php
namespace App\Core;

/** AES-256-GCM for secrets at rest. The key lives in config/config.php, not in the database. */
class Crypto
{
    private static function key(): string { return hash('sha256', $GLOBALS['config']['app_key'], true); }

    public static function encrypt(string $plain): string
    {
        if ($plain === '') { return ''; }
        $iv = random_bytes(12);
        $ct = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        return base64_encode($iv . $tag . $ct);
    }

    public static function decrypt(?string $data): string
    {
        $raw = base64_decode((string)$data, true);
        if (!$raw || strlen($raw) < 29) { return ''; }
        $p = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return $p === false ? '' : $p;
    }

    public static function mask(string $plain): string
    {
        return $plain === '' ? '' : str_repeat('•', 12) . substr($plain, -4);
    }
}
