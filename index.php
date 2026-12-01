<?php

// Front dispatcher for servers running from the project root (e.g. Nginx, PHP built-in server)
if (!defined('PMS_ADMIN_FOLDER')) {
    define('PMS_ADMIN_FOLDER', 'admin');
}

$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '';

if (preg_match('~/(?:' . preg_quote(PMS_ADMIN_FOLDER, '~') . '|setup)(?:/.*)?$~i', $requestPath)) {
    chdir(__DIR__ . '/' . PMS_ADMIN_FOLDER);
    require __DIR__ . '/' . PMS_ADMIN_FOLDER . '/index.php';
} else {
    chdir(__DIR__ . '/public');
    require __DIR__ . '/public/index.php';
}
