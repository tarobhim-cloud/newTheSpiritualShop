<?php
/** Shared start-up for web requests and cron. */
$GLOBALS['config'] ??= require ROOT . '/config/config.php'; // the installer sets it before the file exists

error_reporting(E_ALL);
ini_set('display_errors', !empty($GLOBALS['config']['debug']) ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', ROOT . '/storage/logs/php-error.log');
date_default_timezone_set('Asia/Kolkata');
mb_internal_encoding('UTF-8');

spl_autoload_register(function (string $class) {
    if (strncmp($class, 'App\\', 4) === 0) {
        $file = ROOT . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) { require $file; }
    }
});
if (is_file(ROOT . '/vendor/autoload.php')) { require ROOT . '/vendor/autoload.php'; }
require ROOT . '/app/helpers.php';
