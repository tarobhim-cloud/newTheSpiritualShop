<?php
/** Front controller. Every page request comes through here (see .htaccess). */
if (PHP_SAPI === 'cli-server') { // local development only
    $file = __DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if (is_file($file) && preg_match('~^/(assets|uploads)/|^/install/index\.php~', parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
        return false;
    }
}
define('ROOT', __DIR__);

if (!is_file(ROOT . '/config/config.php')) {
    header('Location: ' . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/install/index.php');
    exit;
}
require ROOT . '/app/bootstrap.php';
App\Core\App::run();
