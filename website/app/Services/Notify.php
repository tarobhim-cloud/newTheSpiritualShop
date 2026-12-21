<?php
namespace App\Services;

use App\Core\DB;

/** In-app notifications plus queued email and WhatsApp. */
class Notify
{
    public static bool $queued = false;

    public static function user(int $userId, string $title, string $body, string $link = '', bool $external = true): void
    {
        DB::insert('notifications', ['user_id' => $userId, 'title' => mb_substr($title, 0, 190), 'body' => mb_substr($body, 0, 600), 'link' => $link]);
        if (!$external) { return; }
        $u = DB::row('SELECT name, email, phone FROM users WHERE id = ?', [$userId]);
        self::email($u['email'], $title, "Namaste {$u['name']},\n\n$body", $link ? abs_url($link) : '', 'View details');
        if (setting('whatsapp_enabled') === '1' && $u['phone'] !== '') {
            DB::insert('message_queue', ['channel' => 'whatsapp', 'recipient' => $u['phone'], 'subject' => $title, 'body' => $body]);
            self::$queued = true;
        }
    }

    public static function admins(string $title, string $body, string $link = ''): void
    {
        foreach (DB::col("SELECT id FROM users WHERE role_id = 1 AND status = 'active'") as $id) { self::user((int)$id, $title, $body, $link, false); }
        if ($to = setting('admin_email')) { self::email($to, $title, $body, $link ? abs_url($link) : '', 'Open in admin'); }
    }

    public static function email(string $to, string $subject, string $text, string $url = '', string $button = ''): void
    {
        $html = partial('email/message', ['subject' => $subject, 'text' => $text, 'url' => $url, 'button' => $button]);
        DB::insert('message_queue', ['channel' => 'email', 'recipient' => $to, 'subject' => mb_substr($subject, 0, 190), 'body' => $html]);
        self::$queued = true;
    }

    /** Sends waiting messages. Each row is claimed first so two processes never send the same one. */
    public static function flush(int $max): int
    {
        if (setting('smtp_host') === '' && setting('mail_method', 'smtp') === 'smtp') { $emailOn = false; } else { $emailOn = true; }
        $n = 0;
        foreach (DB::all("SELECT * FROM message_queue WHERE status = 'queued' AND channel <> 'supabase' AND attempts < 4" . ($emailOn ? '' : " AND channel <> 'email'") . ' ORDER BY id LIMIT ' . $max) as $m) {
            if (!DB::update('message_queue', ['status' => 'sending', 'attempts' => $m['attempts'] + 1], "id = ? AND status = 'queued'", [$m['id']])) { continue; }
            try {
                $m['channel'] === 'email' ? Mailer::send($m['recipient'], $m['subject'], $m['body']) : self::whatsapp($m['recipient'], $m['subject'] . ': ' . $m['body']);
                DB::update('message_queue', ['status' => 'sent', 'error' => ''], 'id = ?', [$m['id']]);
                $n++;
            } catch (\Throwable $e) {
                DB::update('message_queue', ['status' => $m['attempts'] >= 3 ? 'failed' : 'queued', 'error' => mb_substr($e->getMessage(), 0, 250)], 'id = ?', [$m['id']]);
                log_line('mail', "{$m['channel']} #{$m['id']}: " . $e->getMessage());
            }
        }
        return $n;
    }

    /** WhatsApp Cloud API (Meta). Uses an approved template with one body variable. */
    public static function whatsapp(string $phone, string $text): void
    {
        $id = setting('whatsapp_phone_id');
        $token = Settings::get('whatsapp_token');
        if ($id === '' || $token === '') { throw new \RuntimeException('WhatsApp API is not set up'); }
        $ch = curl_init('https://graph.facebook.com/' . setting('whatsapp_api_version', 'v21.0') . '/' . rawurlencode($id) . '/messages');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode(['messaging_product' => 'whatsapp', 'to' => '91' . substr(preg_replace('/\D/', '', $phone), -10), 'type' => 'template', 'template' => ['name' => setting('whatsapp_template', 'store_update'), 'language' => ['code' => setting('whatsapp_lang', 'en')], 'components' => [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => mb_substr(preg_replace('/\s+/', ' ', $text), 0, 900)]]]]]])]);
        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code !== 200) { throw new \RuntimeException('WhatsApp: ' . (json_decode((string)$res, true)['error']['message'] ?? "HTTP $code")); }
    }
}
