<?php
/** Front controller. Every page request comes through here (see .htaccess). */
if (PHP_SAPI === 'cli-server') { // local development only
    $file = __DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if (is_file($file) && preg_match('~^/(assets|uploads)/|^/install/index\.php~', parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
        return false;
    }
}
define('ROOT', __DIR__);

require ROOT . '/app/paths.php';
if (!INSTALLED) {
    header('Location: ' . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/install/index.php');
    exit;
}
require ROOT . '/app/bootstrap.php';
if (DATA !== ROOT && preg_match('~/uploads/((?:[\w-]+/)+[\w-]+\.(?:webp|jpg|png|gif))$~', (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), $m)) { App\Core\Upload::show($m[1]); }
App\Core\App::run();
