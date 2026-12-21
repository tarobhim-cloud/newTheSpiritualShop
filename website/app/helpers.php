<?php
use App\Core\{App, Auth, Csrf, DB, UserError};
use App\Services\Settings;

function e($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function now(): string { return date('Y-m-d H:i:s'); }
function money($v): string
{
    $v = round((float)$v, 2);
    $s = $v < 0 ? '-' : '';
    [$i, $d] = explode('.', number_format(abs($v), 2, '.', ''));
    if (strlen($i) > 3) { $i = preg_replace('/\B(?=(\d{2})+$)/', ',', substr($i, 0, -3)) . ',' . substr($i, -3); }
    return $s . '₹' . $i . ($d === '00' ? '' : '.' . $d);
}
function dt($v, string $f = 'd M Y'): string { return $v ? date($f, strtotime((string)$v)) : '-'; }
function label(string $s): string { return ucwords(str_replace('_', ' ', $s)); }

function base_path(): string { static $b; return $b ??= rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/.'); }
function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['SERVER_PORT'] ?? '') == 443
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}
function url(string $path = ''): string
{
    if (preg_match('~^(https?:|mailto:|tel:|#)~i', $path)) { return $path; }
    return base_path() . '/' . ltrim($path, '/');
}
/** Absolute address built from the configured site address, never from the Host header. */
function abs_url(string $path = ''): string { return preg_match('~^https?:~i', $path) ? $path : rtrim($GLOBALS['config']['app_url'], '/') . '/' . ltrim($path, '/'); }
function asset(string $path): string { $f = ROOT . '/' . $path; return url($path) . '?v=' . (is_file($f) ? substr((string)filemtime($f), -7) : 1); }
function img(?string $path, string $fallback = 'assets/img/art/diya.svg'): string { return url($path ?: $fallback); }

function redirect(string $path): void { header('Location: ' . (preg_match('~^https?://~i', $path) ? $path : url($path))); exit; }
function back(string $fallback = ''): void
{
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    $same = $ref !== '' && parse_url($ref, PHP_URL_HOST) === preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? '');
    header('Location: ' . ($same ? $ref : url($fallback)));
    exit;
}
function flash(string $type, string $msg): void { $_SESSION['flash'][] = [$type, $msg]; }
function is_ajax(): bool { return strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest'; }
function json(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function client_ip(): string { return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'; }
function csrf(): string { return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">'; }

/** Trimmed POST/GET string, cut to a length. */
function post(string $k, string $d = '', int $max = 60000): string { $v = $_POST[$k] ?? $d; return is_string($v) ? mb_substr(trim($v), 0, $max) : $d; }
function get(string $k, string $d = ''): string { $v = $_GET[$k] ?? $d; return is_string($v) ? mb_substr(trim($v), 0, 200) : $d; }
function old(string $k, $d = ''): string { $v = $GLOBALS['old_input'][$k] ?? $d; return is_array($v) ? '' : (string)$v; }

function need(string $k, string $label, int $max = 190): string
{
    $v = post($k);
    if ($v === '') { throw new UserError("Please fill in: $label."); }
    if (mb_strlen($v) > $max) { throw new UserError("$label is too long (up to $max characters)."); }
    return $v;
}
function need_email(string $k = 'email'): string
{
    $v = mb_strtolower(need($k, 'Email'));
    if (!filter_var($v, FILTER_VALIDATE_EMAIL)) { throw new UserError('Please enter a valid email address.'); }
    return $v;
}
function clean_phone(string $v, string $label = 'mobile number'): string
{
    $d = preg_replace('/\D/', '', $v);
    if (strlen($d) === 12 && str_starts_with($d, '91')) { $d = substr($d, 2); }
    if (strlen($d) === 11 && $d[0] === '0') { $d = substr($d, 1); }
    if (!preg_match('/^[6-9]\d{9}$/', $d)) { throw new UserError("Please enter a valid 10-digit $label."); }
    return $d;
}
function need_pin(string $k = 'pincode'): string
{
    $v = post($k);
    if (!preg_match('/^[1-9]\d{5}$/', $v)) { throw new UserError('Please enter a valid 6-digit PIN code.'); }
    return $v;
}
function amount(string $k, string $label): float
{
    $v = str_replace([',', '₹', ' '], '', post($k, '0'));
    if ($v === '') { return 0.0; }
    if (!is_numeric($v) || $v < 0 || $v > 9999999) { throw new UserError("$label must be a number."); }
    return round((float)$v, 2);
}

function slugify(string $s): string
{
    $s = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(function_exists('iconv') ? (string)@iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) : $s)), '-');
    return $s !== '' ? substr($s, 0, 110) : 'item-' . bin2hex(random_bytes(3));
}
function unique_slug(string $table, string $text, int $ignore = 0): string
{
    $base = slugify($text);
    $s = $base;
    for ($i = 2; DB::val("SELECT id FROM `$table` WHERE slug = ? AND id <> ?", [$s, $ignore]); $i++) { $s = "$base-$i"; }
    return $s;
}
function ref_no(string $prefix): string { return $prefix . date('ymd') . strtoupper(bin2hex(random_bytes(3))); }

function setting(string $k, string $d = ''): string { return Settings::get($k, $d); }
function audit(string $action, string $entity = '', $id = '', string $detail = ''): void
{
    DB::insert('audit_logs', ['user_id' => Auth::id() ?: null, 'action' => $action, 'entity' => $entity, 'entity_id' => (string)$id, 'detail' => mb_substr($detail, 0, 500), 'ip' => client_ip()]);
}
function log_line(string $file, string $msg): void
{
    @file_put_contents(ROOT . "/storage/logs/$file-" . date('Y-m') . '.log', '[' . now() . '] ' . str_replace(["\r", "\n"], ' ', $msg) . "\n", FILE_APPEND | LOCK_EX);
}

/** Keeps basic formatting from the admin editor and drops scripts, handlers and unsafe links. */
function clean_html(string $html): string
{
    $html = strip_tags($html, '<p><br><h2><h3><h4><ul><ol><li><strong><b><em><i><u><a><blockquote><table><thead><tbody><tr><th><td><img><hr><div><span>');
    return preg_replace_callback('/<(\/?)([a-z0-9]+)([^>]*)>/i', function ($m) {
        $tag = strtolower($m[2]);
        if ($m[1]) { return "</$tag>"; }
        $keep = '';
        foreach (['a' => ['href'], 'img' => ['src', 'alt'], 'td' => ['colspan'], 'th' => ['colspan']][$tag] ?? [] as $attr) {
            if (preg_match('/\b' . $attr . '\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $m[3], $a)) {
                $v = html_entity_decode($a[2] !== '' ? $a[2] : ($a[3] ?? ''), ENT_QUOTES, 'UTF-8');
                if (in_array($attr, ['href', 'src'], true) && !preg_match('~^(https?://|mailto:|tel:|/|#|[\w-]+(/|$))~i', trim($v))) { continue; }
                $keep .= " $attr=\"" . e(trim($v)) . '"';
            }
        }
        return "<$tag$keep>";
    }, $html);
}
/** Shows text that may be HTML from the editor or plain text with line breaks. */
function rich(?string $s): string
{
    $s = (string)$s;
    return preg_match('/<(p|h2|h3|ul|ol|br|div|table)\b/i', $s) ? clean_html($s) : nl2br(e($s));
}

/** Renders a view inside a layout. The layout reads $content. */
function view(string $name, array $data = [], ?string $layout = 'layouts/site'): void
{
    $content = partial($name, $data);
    echo $layout ? partial($layout, $data + ['content' => $content]) : $content;
}
function partial(string $__name, array $__data = []): string
{
    extract($__data, EXTR_SKIP);
    ob_start();
    try { require ROOT . '/app/Views/' . $__name . '.php'; } catch (\Throwable $e) { ob_end_clean(); throw $e; }
    return ob_get_clean();
}
function panel(string $name, array $data = []): void { view($name, $data, 'layouts/panel'); }
function nonce(): string { return App::$nonce; }

function icon(string $n): string { return '<i class="bi bi-' . $n . '" aria-hidden="true"></i>'; }
function badge(string $status): string
{
    static $c = ['paid' => 'ok', 'delivered' => 'ok', 'completed' => 'ok', 'approved' => 'ok', 'active' => 'ok', 'accepted' => 'ok', 'confirmed' => 'ok', 'verified' => 'ok', 'sent' => 'ok', 'answered' => 'ok', 'payment_successful' => 'ok',
        'pending' => 'warn', 'under_review' => 'warn', 'pending_payment' => 'warn', 'unpaid' => 'warn', 'created' => 'warn', 'booking_requested' => 'warn', 'refund_initiated' => 'warn', 'refund_pending' => 'warn', 'requested' => 'warn', 'initiated' => 'warn', 'rescheduled' => 'warn', 'open' => 'warn', 'new' => 'warn', 'in_payout' => 'warn', 'queued' => 'warn', 'partially_refunded' => 'warn',
        'cancelled' => 'bad', 'failed' => 'bad', 'rejected' => 'bad', 'suspended' => 'bad', 'inactive' => 'bad', 'revoked' => 'bad', 'reversed' => 'bad'];
    return '<span class="tag tag-' . ($c[$status] ?? 'info') . '">' . e(label($status)) . '</span>';
}
function stars(float $r): string
{
    $o = '<span class="stars" role="img" aria-label="' . number_format($r, 1) . ' out of 5">';
    for ($i = 1; $i <= 5; $i++) { $o .= icon($r >= $i - 0.25 ? 'star-fill' : ($r >= $i - 0.75 ? 'star-half' : 'star')); }
    return $o . '</span>';
}
function pager(array $p): string
{
    if ($p['pages'] < 2) { return ''; }
    $q = $_GET;
    $link = function (int $n, string $t, bool $on = true) use ($q, $p) {
        $q['page'] = $n;
        return '<li class="page-item' . ($n === $p['page'] ? ' active' : '') . ($on ? '' : ' disabled') . '"><a class="page-link" href="?' . e(http_build_query($q)) . '">' . $t . '</a></li>';
    };
    $o = '<nav aria-label="Pages"><ul class="pagination flex-wrap">' . $link(max(1, $p['page'] - 1), 'Previous', $p['page'] > 1);
    for ($i = max(1, $p['page'] - 2); $i <= min($p['pages'], $p['page'] + 2); $i++) { $o .= $link($i, (string)$i); }
    return $o . $link(min($p['pages'], $p['page'] + 1), 'Next', $p['page'] < $p['pages']) . '</ul></nav>';
}
function wa_link(string $number, string $text = ''): string { $d = preg_replace('/\D/', '', $number); return 'https://wa.me/' . (strlen($d) === 10 ? '91' . $d : $d) . ($text !== '' ? '?text=' . rawurlencode($text) : ''); }
const STATES = ['Andhra Pradesh', 'Arunachal Pradesh', 'Assam', 'Bihar', 'Chhattisgarh', 'Goa', 'Gujarat', 'Haryana', 'Himachal Pradesh', 'Jharkhand', 'Karnataka', 'Kerala', 'Madhya Pradesh', 'Maharashtra', 'Manipur', 'Meghalaya', 'Mizoram', 'Nagaland', 'Odisha', 'Punjab', 'Rajasthan', 'Sikkim', 'Tamil Nadu', 'Telangana', 'Tripura', 'Uttar Pradesh', 'Uttarakhand', 'West Bengal', 'Andaman and Nicobar Islands', 'Chandigarh', 'Dadra and Nagar Haveli and Daman and Diu', 'Delhi', 'Jammu and Kashmir', 'Ladakh', 'Lakshadweep', 'Puducherry'];
function state_options(string $cur = ''): string
{
    $o = '<option value="">Select state</option>';
    foreach (STATES as $s) { $o .= '<option' . ($s === $cur ? ' selected' : '') . '>' . e($s) . '</option>'; }
    return $o;
}
function need_state(string $k = 'state'): string { $v = post($k); if (!in_array($v, STATES, true)) { throw new UserError('Please select your state.'); } return $v; }
function csv_out(string $file, array $head, iterable $rows): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $file . '-' . date('Ymd') . '.csv"');
    $f = fopen('php://output', 'w');
    fwrite($f, "\xEF\xBB\xBF");
    fputcsv($f, $head, ',', '"', '');
    foreach ($rows as $r) { // stop spreadsheet formulas hidden in customer text
        fputcsv($f, array_map(fn($v) => is_string($v) && $v !== '' && !is_numeric($v) && strpbrk($v[0], "=+-@\t") !== false ? "'" . $v : $v, array_values($r)), ',', '"', '');
    }
    exit;
}
