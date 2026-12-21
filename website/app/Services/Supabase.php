<?php
namespace App\Services;

use App\Core\{Auth, DB};

/**
 * Copies each filled form to the form_submissions table in Supabase.
 * MySQL stays the main store. A copy waits in message_queue until Supabase has accepted it.
 * Callers pass only the fields to share: never passwords, documents or bank details.
 */
class Supabase
{
    public static bool $queued = false;

    public static function on(): bool
    {
        return setting('supabase_enabled') === '1' && setting('supabase_url') !== '' && setting('supabase_key') !== '';
    }

    /** Never throws: a problem here must not stop the visitor's form. */
    public static function save(string $form, array $d, array $details = []): void
    {
        try {
            if (!self::on()) { return; }
            DB::insert('message_queue', ['channel' => 'supabase', 'recipient' => $form, 'subject' => '', 'body' => json_encode(self::row($form, $d, $details), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)]);
            self::$queued = true;
        } catch (\Throwable $e) { log_line('app', 'Supabase queue: ' . $e->getMessage()); }
    }

    private static function row(string $form, array $d, array $details): array
    {
        $b = random_bytes(16);
        $b[6] = chr(ord($b[6]) & 0x0f | 0x40);
        $b[8] = chr(ord($b[8]) & 0x3f | 0x80);
        $r = ['id' => vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4)), 'form_type' => $form, 'submitted_at' => date('c')];
        foreach (['name' => 200, 'email' => 254, 'phone' => 30, 'message' => 5000, 'reference' => 100] as $k => $max) {
            $v = trim((string)($d[$k] ?? ''));
            $r[$k] = $v === '' ? null : mb_substr($v, 0, $max);
        }
        $r['details'] = (object)array_filter($details, fn($v) => $v !== '' && $v !== null && $v !== []);
        return $r;
    }

    /** Sends waiting rows. After a failure a row waits 10 minutes, and is kept until it succeeds. */
    public static function flush(int $max): void
    {
        if (!self::on()) { return; }
        foreach (DB::all("SELECT * FROM message_queue WHERE channel = 'supabase' AND status = 'queued' AND (attempts = 0 OR updated_at < ?) ORDER BY id LIMIT " . $max, [date('Y-m-d H:i:s', time() - 600)]) as $m) {
            if (!DB::update('message_queue', ['status' => 'sending', 'attempts' => min(250, $m['attempts'] + 1)], "id = ? AND status = 'queued'", [$m['id']])) { continue; }
            try {
                self::send($m['body']);
                DB::update('message_queue', ['status' => 'sent', 'error' => ''], 'id = ?', [$m['id']]);
            } catch (\Throwable $e) {
                DB::update('message_queue', ['status' => 'queued', 'error' => mb_substr($e->getMessage(), 0, 250)], 'id = ?', [$m['id']]);
                log_line('app', "Supabase #{$m['id']}: " . $e->getMessage());
                return; // most likely the service or the key, so do not make the others wait too
            }
        }
    }

    /** Adds one marked row, so the whole path is proven and not just the key. */
    public static function test(): void
    {
        self::send(json_encode(self::row('connection_test', ['name' => setting('site_name'), 'message' => 'Test from the admin panel'], [])));
    }

    public static function waiting(): int
    {
        return (int)DB::val("SELECT COUNT(*) FROM message_queue WHERE channel = 'supabase' AND status <> 'sent'");
    }

    private static function send(string $json): void
    {
        $url = rtrim(setting('supabase_url'), '/');
        $key = Settings::get('supabase_key');
        if ($key === '' || !preg_match('~^https://[a-z0-9.-]+$~i', $url)) { throw new \RuntimeException('Enter the Project URL (https://….supabase.co) and the key.'); }
        $h = ['Content-Type: application/json', 'Prefer: return=minimal', 'apikey: ' . $key];
        if (str_starts_with($key, 'eyJ')) { $h[] = 'Authorization: Bearer ' . $key; } // older style keys
        $ch = curl_init($url . '/rest/v1/form_submissions');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => $h, CURLOPT_POSTFIELDS => $json]);
        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        $j = json_decode((string)$res, true);
        if ($code === 201 || ($code === 409 && ($j['code'] ?? '') === '23505')) { return; } // 23505: an earlier try already saved it
        throw new \RuntimeException('Supabase: ' . ($j['message'] ?? ($err ?: "HTTP $code")));
    }
}
