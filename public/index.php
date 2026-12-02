<?php
if (is_file('../config/config.php')) require_once '../config/config.php';
if(!defined('PMS_ADMIN_FOLDER')) define('PMS_ADMIN_FOLDER', 'admin');

// If the web server (such as Nginx) routed an admin request to the public front controller
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '';
if (preg_match('~/(?:' . preg_quote(PMS_ADMIN_FOLDER, '~') . ')(?:/.*)?$~i', $requestPath)) {
    chdir(__DIR__ . '/../' . PMS_ADMIN_FOLDER);
    require __DIR__ . '/../' . PMS_ADMIN_FOLDER . '/index.php';
    exit;
}

require_once '../common/core/Autoloader.php';

use DevCarl\Common\Core\Bootstrap;
use DevCarl\Core\Router;

define('ADMIN', false);

$bootstrap = new Bootstrap();
$bootstrap->init();

$db = $bootstrap->getDb();

$router = new Router($db, $bootstrap);
$router->route();