<?php
/** Installation wizard. It locks itself when it finishes. */
define('ROOT', dirname(__DIR__));
header('X-Robots-Tag: noindex');
header('X-Frame-Options: DENY');
$base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'], 2)), '/.');
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

function page(int $step, string $title, string $body): void
{
    global $base, $h;
    $names = ['Welcome', 'Requirements', 'Database', 'Website', 'Admin account', 'Import', 'Complete'];
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Install: ' . $h($title) . '</title><link rel="stylesheet" href="' . $base . '/assets/vendor/bootstrap.min.css"><link rel="stylesheet" href="' . $base . '/assets/css/fonts.css"><link rel="stylesheet" href="' . $base . '/assets/css/site.css"></head><body style="background:var(--cream)"><main class="container" style="max-width:760px;padding:2rem 1rem 4rem"><p class="text-center"><img src="' . $base . '/assets/img/logo.webp" width="190" alt="The Spiritual Shop"></p>';
    if ($step) { echo '<ol class="steps justify-content-center">'; foreach ($names as $i => $n) { echo '<li class="' . ($i + 1 < $step ? 'ok' : ($i + 1 === $step ? 'on' : '')) . '">' . $n . '</li>'; } echo '</ol>'; }
    echo '<div class="box"><h1>' . $h($title) . "</h1>$body</div></main></body></html>";
    exit;
}

require ROOT . '/app/paths.php';
if (!INSTALLED) { // keep private data beside the website folder when the server allows it
    $out = data_dir_beside();
    if (!@is_dir($out)) { @mkdir($out, 0755); }
    define('DATA', @is_dir($out) && @is_writable($out) ? $out : ROOT);
}
if (INSTALLED || is_file(DATA . '/storage/installed.lock') || is_file(ROOT . '/storage/installed.lock')) {
    if (empty($_GET['done'])) { http_response_code(403); page(0, 'Already installed', '<p>This website is installed and the installer is locked.</p><p class="mb-0"><a class="btn btn-primary" href="' . $base . '/">Open the website</a></p>'); }
}

session_name('tss_install');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'path' => $base . '/install']);
session_start();
$S = &$_SESSION['i'];
$S ??= ['token' => bin2hex(random_bytes(16)), 'max' => 1];

if (!empty($_GET['done'])) { // shown once, straight after installing
    $d = $S['result'] ?? null;
    if (!$d) { header('Location: ' . $base . '/'); exit; }
    $_SESSION = [];
    session_destroy();
    page(7, 'Installation complete', '<p>' . $h($d['site']) . ' is ready. The installer is now locked.</p><table class="spec mb-4"><tr><th>Website</th><td><a href="' . $base . '/">' . $h($d['url']) . '/</a></td></tr><tr><th>Admin login</th><td><a href="' . $base . '/admin/login">' . $h($d['url']) . '/admin/login</a><br>' . $h($d['admin']) . ', with the password you chose</td></tr><tr><th>Customer login</th><td>' . $h($d['url']) . '/login</td></tr><tr><th>Pandit login</th><td>' . $h($d['url']) . '/pandit/login</td></tr>' . ($d['pw'] ? '<tr><th>Demo pandit</th><td>demo.pandit1@example.com<br>Password: <strong>' . $h($d['pw']) . '</strong><br><span class="small">Shown only now, so note it if you want to try the pandit dashboard.</span></td></tr>' : '') . '</table><h2>Do these next</h2><ol><li>Delete the <strong>install</strong> folder from the server.</li><li>Admin, Payment gateway: enter your Cashfree keys and add the webhook URL shown there.</li><li>Admin, Website settings, Email and alerts: enter SMTP details and send a test email.</li><li>Replace the sample products, prices and photos with your own.</li></ol><a class="btn btn-primary" href="' . $base . '/admin/login">Go to admin login</a>');
}

$old = fn(string $k, string $d = '') => $h($S['f'][$k] ?? $d);
$csrf = '<input type="hidden" name="token" value="' . $S['token'] . '">';
$in = fn(string $k, string $l, string $d = '', string $type = 'text', string $help = '', bool $req = true) => '<div class="mb-3"><label class="form-label' . ($req ? ' req' : '') . '" for="' . $k . '">' . $l . '</label><input class="form-control" id="' . $k . '" name="' . $k . '" type="' . $type . '"' . ($req ? ' required' : '') . ($type === 'password' ? ' autocomplete="new-password"' : ' value="' . $old($k, $d) . '"') . '>' . ($help ? '<p class="form-text mb-0">' . $help . '</p>' : '') . '</div>';

// ---- Requirement checks -------------------------------------------------------
$checks = [['PHP 8.2 or newer', PHP_VERSION_ID >= 80200, 'Yours is ' . PHP_VERSION . '. Change it in hPanel (Advanced, PHP Configuration) or cPanel (Select PHP Version).']];
foreach (['pdo_mysql' => 'MySQL', 'mbstring' => 'Hindi text', 'openssl' => 'encryption', 'curl' => 'payment gateway', 'fileinfo' => 'safe uploads', 'gd' => 'images'] as $x => $w) { $checks[] = ["PHP extension $x ($w)", extension_loaded($x), 'Switch it on in the PHP extensions list of your hosting panel.']; }
foreach (['config', 'storage', 'storage/digital', 'storage/documents', 'storage/logs', 'storage/cache', 'uploads'] as $x) {
    if (!is_dir(DATA . "/$x")) { @mkdir(DATA . "/$x", 0755, true); }
    $checks[] = ["Folder $x can be written", is_writable(DATA . "/$x"), 'Set the folder permission to 755 in File Manager.'];
}
if (DATA !== ROOT) {
    foreach (['storage/.htaccess' => '.htaccess', 'storage/digital/nitya-puja-checklist.pdf' => 'storage/digital/nitya-puja-checklist.pdf'] as $from => $to) {
        if (!is_file(DATA . "/$to")) { @copy(ROOT . "/$from", DATA . "/$to"); }
    }
    $checks[] = ['Private folder is protected', is_file(DATA . '/.htaccess'), 'Set the folder permission of ' . basename(DATA) . ' to 755 in File Manager.'];
}
$pass = !array_filter($checks, fn($c) => !$c[1]);

$step = min(6, max(1, (int)($_GET['step'] ?? 1)));
if ($step > $S['max']) { $step = $S['max']; }
if (!$pass && $step > 2) { $step = 2; }
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($S['token'], (string)($_POST['token'] ?? ''))) { $err = 'The form expired. Please send it again.'; }
    else {
        foreach ($_POST as $k => $v) { if (is_string($v) && !in_array($k, ['token', 'db_pass', 'admin_pass', 'admin_pass2'], true)) { $S['f'][$k] = trim($v); } }
        $f = $S['f'] ?? [];
        try {
            if ($step === 3) {
                if (!preg_match('/^[\w.:\/-]+$/', $f['db_host']) || !preg_match('/^[\w$-]+$/', $f['db_name'])) { throw new RuntimeException('Please check the database host and name.'); }
                $S['db_pass'] = (string)($_POST['db_pass'] ?? '');
                $pdo = db_open($f, $S['db_pass']);
                if ($pdo->query("SHOW TABLES LIKE 'users'")->fetch() || $pdo->query("SHOW TABLES LIKE 'products'")->fetch()) { throw new RuntimeException('This database already has tables in it. Please use a new, empty database.'); }
            } elseif ($step === 4) {
                if (!filter_var($f['app_url'], FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $f['app_url'])) { throw new RuntimeException('The website address must start with https:// or http://'); }
                if (!filter_var($f['email'], FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Please enter a valid public email.'); }
                $S['f']['phone'] = substr(preg_replace('/\D/', '', $f['phone']), -10);
                if (!preg_match('/^[6-9]\d{9}$/', $S['f']['phone'])) { throw new RuntimeException('Please enter a 10-digit mobile number.'); }
                $S['f']['samples'] = isset($_POST['samples']) ? '1' : '0';
            } elseif ($step === 5) {
                $pw = (string)($_POST['admin_pass'] ?? '');
                if (!filter_var($f['admin_email'], FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Please enter a valid email.'); }
                if (strlen($pw) < 10 || !preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) { throw new RuntimeException('Use at least 10 characters with letters and numbers.'); }
                if ($pw !== ($_POST['admin_pass2'] ?? '')) { throw new RuntimeException('The two passwords do not match.'); }
                $S['hash'] = password_hash($pw, PASSWORD_DEFAULT);
            } elseif ($step === 6) { install($f, $S); }
            $S['max'] = max($S['max'], min(6, $step + 1));
            session_write_close();
            header('Location: ?' . ($step === 6 ? 'done=1' : 'step=' . ($step + 1)));
            exit;
        } catch (PDOException $e) {
            $err = str_contains($e->getMessage(), 'Access denied') ? 'The database refused this user name and password. Check them, and that the user is added to the database with all privileges.' : 'Database error: ' . $e->getMessage();
        } catch (Throwable $e) { $err = $e->getMessage(); }
    }
}

function db_open(array $f, string $pass): PDO
{
    require_once ROOT . '/app/Core/DB.php';
    return App\Core\DB::connect($f['db_host'], $f['db_port'] ?: 3306, $f['db_name'], $f['db_user'], $pass);
}

/** Creates the tables and content, then writes config.php last. A failure removes what it created. */
function install(array $f, array &$S): void
{
    set_time_limit(180);
    $config = ['db' => ['host' => $f['db_host'], 'port' => (int)($f['db_port'] ?: 3306), 'name' => $f['db_name'], 'user' => $f['db_user'], 'pass' => $S['db_pass']], 'app_url' => rtrim($f['app_url'], '/'), 'app_key' => base64_encode(random_bytes(32)), 'debug' => false];
    $pdo = db_open($f, $S['db_pass']);
    if ($pdo->query("SHOW TABLES LIKE 'users'")->fetch()) { throw new RuntimeException('This database already has tables in it. Please use a new, empty database.'); }
    $GLOBALS['config'] = $config;
    require_once ROOT . '/app/bootstrap.php';
    App\Core\DB::use($pdo);
    $sql = preg_replace('/^--.*$/m', '', file_get_contents(ROOT . '/database/schema.sql'));
    preg_match_all('/CREATE TABLE (\w+)/', $sql, $t);
    try {
        foreach (preg_split('/;\s*(?:\n|$)/', $sql) as $q) { if (trim($q) !== '') { $pdo->exec($q); } }
        require_once __DIR__ . '/seed.php';
        $pw = App\Core\DB::tx(function () use ($f, $S) {
            $id = App\Core\DB::insert('users', ['role_id' => 1, 'name' => $f['admin_name'], 'email' => mb_strtolower($f['admin_email']), 'phone' => $f['phone'], 'password_hash' => $S['hash']]);
            App\Core\DB::insert('admin_users', ['user_id' => $id]);
            return seed_content($f, $f['samples'] === '1');
        });
        $file = DATA . '/config/config.php';
        if (file_put_contents($file, "<?php\n// Written by the installer. Keep app_key safe: saved payment keys cannot be read without it.\nreturn " . var_export($config, true) . ";\n", LOCK_EX) === false) { throw new RuntimeException('Could not write config/config.php. Set the config folder permission to 755.'); }
        @chmod($file, 0640);
    } catch (Throwable $e) {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($t[1] as $n) { $pdo->exec("DROP TABLE IF EXISTS `$n`"); }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        throw $e;
    }
    file_put_contents(DATA . '/storage/installed.lock', date('c'));
    $S = ['token' => $S['token'], 'max' => 6, 'result' => ['site' => $f['site_name'], 'url' => $config['app_url'], 'admin' => $f['admin_email'], 'pw' => $pw]];
}

$msg = $err ? '<div class="alert alert-danger">' . $h($err) . '</div>' : '';
$form = fn(string $fields, string $btn) => $msg . '<form method="post" action="?step=' . $step . '">' . $csrf . $fields . '<button class="btn btn-primary btn-lg">' . $btn . '</button></form>';
switch ($step) {
    case 1: page(1, 'Shubh Aarambh', $form('<p>This wizard sets up your shop, pandit booking and admin panel. It takes about five minutes.</p><p>Keep these ready:</p><ul><li>The name, user and password of a new, empty MySQL database</li><li>Your website address, with SSL already active</li></ul>', 'Start'));
    case 2:
        $r = '<table class="spec mb-3">';
        foreach ($checks as [$l, $ok, $fix]) { $r .= "<tr><th style=\"width:60%\">$l</th><td>" . ($ok ? '<span class="tag tag-ok">OK</span>' : '<span class="tag tag-bad">Needed</span> <span class="small">' . $h($fix) . '</span>') . '</td></tr>'; }
        page(2, 'Server requirements', $pass ? $form($r . '</table><p>' . (DATA !== ROOT ? 'Your settings, uploads and private files will be kept in <strong>' . $h(DATA) . '</strong>, outside the website folder. Updates from GitHub do not touch it.' : '<strong>Do not connect this website to GitHub updates.</strong> The server does not allow a folder outside the website folder, so an update from GitHub would delete your settings and uploads.') . '</p>', 'Continue') : $r . '</table><a class="btn btn-primary" href="?step=2">Check again</a>');
    case 3: page(3, 'Database configuration', $form('<p>Create the database in hPanel (Databases, MySQL) or cPanel (MySQL Databases), then copy the details here.</p>' . $in('db_host', 'Host', 'localhost') . $in('db_port', 'Port', '3306') . $in('db_name', 'Database name', '', 'text', 'Usually starts with your hosting user name, such as u123456_shop.') . $in('db_user', 'Database user') . $in('db_pass', 'Password', '', 'password', '', false), 'Connect and continue'));
    case 4:
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        page(4, 'Website configuration', $form($in('site_name', 'Website name', 'The Spiritual Shop') . $in('app_url', 'Website address', ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '') . $base, 'url', 'Use the https:// address customers will type. Payment and email links use it.') . $in('phone', 'Mobile and WhatsApp number', '9839011533', 'tel') . $in('email', 'Public email', '', 'email', 'Shown on the contact page and policies.') . '<div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="samples" name="samples" value="1"' . (($S['f']['samples'] ?? '1') === '1' ? ' checked' : '') . '><label class="form-check-label" for="samples">Add sample products and demo pandits. You can remove them later in one click.</label></div>', 'Continue'));
    case 5: page(5, 'Create admin account', $form($in('admin_name', 'Your name') . $in('admin_email', 'Email', '', 'email', 'You log in with this, and new orders are announced here.') . $in('admin_pass', 'Password', '', 'password', 'At least 10 characters, with letters and numbers.') . $in('admin_pass2', 'Password again', '', 'password'), 'Continue'));
    case 6: page(6, 'Import database', $form('<p>Everything is ready. This creates the tables in <strong>' . $old('db_name') . '</strong> and adds your categories, pages' . (($S['f']['samples'] ?? '') === '1' ? ', sample products and demo pandits' : '') . '.</p>', 'Install now'));
}
