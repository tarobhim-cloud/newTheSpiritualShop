<?php
namespace App\Services;

use App\Core\DB;

/** Housekeeping. Runs from cron.php, or from normal traffic when no cron job is set up. */
class Cron
{
    /** Runs at most once every 10 minutes from page visits. */
    public static function maybe(): void
    {
        $f = DATA . '/storage/cache/cron.txt';
        if (is_file($f) && time() - filemtime($f) < 600) { return; }
        touch($f);
        self::run();
    }

    public static function run(): void
    {
        foreach ([
            [Payments::class, 'sweep'], [Orders::class, 'expire'], [Bookings::class, 'expire'], [Bookings::class, 'remind'], [Refunds::class, 'poll'],
            [self::class, 'clean'],
        ] as $job) {
            try { $job(); } catch (\Throwable $e) { log_line('app', 'Cron ' . $job[1] . ': ' . $e->getMessage()); }
        }
        Supabase::flush(50);
        Notify::flush(20);
    }

    public static function clean(): void
    {
        DB::run('DELETE FROM rate_limits WHERE created_at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
        DB::run('DELETE FROM password_resets WHERE expires_at < ?', [date('Y-m-d H:i:s', time() - 7 * 86400)]);
        DB::run("DELETE FROM message_queue WHERE status IN ('sent','failed') AND created_at < ?", [date('Y-m-d H:i:s', time() - 60 * 86400)]);
        // A message left in "sending" by a stopped process goes back in the queue.
        DB::run("UPDATE message_queue SET status = 'queued' WHERE status = 'sending' AND updated_at < ?", [date('Y-m-d H:i:s', time() - 900)]);
    }
}
