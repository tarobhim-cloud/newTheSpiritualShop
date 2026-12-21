<?php
namespace App\Core;

class RateLimit
{
    private static function key(string $k): string { return hash('sha256', $k); }

    public static function count(string $k, int $seconds): int
    {
        return (int)DB::val('SELECT COUNT(*) FROM rate_limits WHERE bucket = ? AND created_at > ?', [self::key($k), date('Y-m-d H:i:s', time() - $seconds)]);
    }

    public static function hit(string $k): void { DB::insert('rate_limits', ['bucket' => self::key($k), 'created_at' => now()]); }

    /** Counts this call and stops when the limit is passed. */
    public static function guard(string $k, int $max, int $seconds): void
    {
        $k .= ':' . client_ip();
        if (self::count($k, $seconds) >= $max) { throw new UserError('Too many requests. Please wait a few minutes and try again.'); }
        self::hit($k);
    }
}
