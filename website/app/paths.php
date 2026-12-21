<?php
/**
 * DATA is the folder for everything that belongs to this installation: config/, storage/ and uploads/.
 * It sits next to the website folder (public_html-data beside public_html), because updating
 * from GitHub on Hostinger deletes every file inside public_html that is not in the repository.
 * If the server does not allow a folder there, the website folder itself is used.
 */
function data_dir_beside(): string { return dirname(ROOT) . '/' . basename(ROOT) . '-data'; }

if (is_file(ROOT . '/config/config.php')) { define('DATA', ROOT); }
elseif (@is_file(data_dir_beside() . '/config/config.php')) { define('DATA', data_dir_beside()); }
define('INSTALLED', defined('DATA'));
