<?php
namespace App\Services;

/** Small SMTP client: implicit TLS (465), STARTTLS (587) and AUTH LOGIN. */
class Mailer
{
    private static function clean(string $s): string { return trim(str_replace(["\r", "\n"], ' ', $s)); }
    private static function word(string $s): string { return preg_match('/[^\x20-\x7e]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s; }

    public static function send(string $to, string $subject, string $html): void
    {
        $from = setting('mail_from') ?: setting('smtp_user') ?: setting('contact_email');
        if (!filter_var($from, FILTER_VALIDATE_EMAIL) || !filter_var($to, FILTER_VALIDATE_EMAIL)) { throw new \RuntimeException('Sender or recipient address is not valid'); }
        $name = self::word(str_replace(['"', '<', '>'], '', self::clean(setting('site_name', 'The Spiritual Shop'))));
        $b = 'b' . bin2hex(random_bytes(10));
        $text = trim(html_entity_decode(strip_tags(preg_replace(['~<(style|head)\b.*?</\1>~is', '~<a [^>]*href="([^"]+)"[^>]*>(.*?)</a>~is', '~<(br|/p|/h\d|/tr)[^>]*>~i'], ['', '$2: $1', "\n"], $html)), ENT_QUOTES, 'UTF-8'));
        $head = ['From: "' . $name . '" <' . $from . '>', 'MIME-Version: 1.0', 'Content-Type: multipart/alternative; boundary="' . $b . '"', 'Date: ' . date('r'), 'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . substr(strrchr($from, '@'), 1) . '>'];
        $body = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode(preg_replace("/\n\s*\n+/", "\n\n", $text)))
            . "--$b\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) . "--$b--\r\n";
        $subject = self::word(self::clean($subject));

        if (setting('mail_method', 'smtp') === 'php') {
            if (!mail($to, $subject, $body, implode("\r\n", $head), '-f' . escapeshellarg($from))) { throw new \RuntimeException('PHP mail() was refused by the server'); }
            return;
        }
        self::smtp($from, $to, implode("\r\n", array_merge($head, ["To: <$to>", "Subject: $subject"])) . "\r\n\r\n" . $body);
    }

    private static function smtp(string $from, string $to, string $data): void
    {
        $host = setting('smtp_host');
        $port = (int)setting('smtp_port', '465');
        $enc = setting('smtp_encryption', $port === 465 ? 'ssl' : 'tls');
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host]]);
        $s = @stream_socket_client(($enc === 'ssl' ? 'ssl://' : 'tcp://') . "$host:$port", $no, $err, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$s) { throw new \RuntimeException("Could not connect to $host:$port. $err"); }
        stream_set_timeout($s, 20);
        $cmd = function (?string $line, array $ok) use ($s) {
            if ($line !== null) { fwrite($s, $line . "\r\n"); }
            $r = '';
            do { $l = fgets($s, 1024); if ($l === false) { throw new \RuntimeException('The mail server closed the connection'); } $r .= $l; } while (isset($l[3]) && $l[3] === '-');
            if (!in_array((int)substr($r, 0, 3), $ok, true)) { throw new \RuntimeException('Mail server said: ' . trim($r)); }
            return $r;
        };
        try {
            $me = parse_url($GLOBALS['config']['app_url'], PHP_URL_HOST) ?: 'localhost';
            $cmd(null, [220]);
            $cmd("EHLO $me", [250]);
            if ($enc === 'tls') {
                $cmd('STARTTLS', [220]);
                if (!stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) { throw new \RuntimeException('Secure connection to the mail server failed'); }
                $cmd("EHLO $me", [250]);
            }
            if (setting('smtp_user') !== '') {
                $cmd('AUTH LOGIN', [334]);
                $cmd(base64_encode(setting('smtp_user')), [334]);
                $cmd(base64_encode(setting('smtp_pass')), [235]);
            }
            $cmd("MAIL FROM:<$from>", [250]);
            $cmd("RCPT TO:<$to>", [250, 251]);
            $cmd('DATA', [354]);
            $cmd(preg_replace('/^\./m', '..', $data) . "\r\n.", [250]);
            fwrite($s, "QUIT\r\n");
        } finally { fclose($s); }
    }
}
