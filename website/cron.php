<?php
/**
 * Optional cron job, every 10 minutes:
 *   php /home/USER/public_html/cron.php
 * or by web address with the token shown in Admin > Settings > Email and alerts.
 */
define('ROOT', __DIR__);
require ROOT . '/app/paths.php';
if (!INSTALLED) { exit('Not installed'); }
require ROOT . '/app/bootstrap.php';
if (PHP_SAPI !== 'cli') {
    $t = App\Services\Settings::get('cron_token');
    if ($t === '' || !hash_equals($t, (string)($_GET['token'] ?? ''))) { http_response_code(403); exit('Forbidden'); }
}
touch(DATA . '/storage/cache/cron.txt');
App\Services\Cron::run();
echo 'Done ' . date('Y-m-d H:i:s') . "\n";
