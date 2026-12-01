<?php

if (!defined('PMS_ROUTED_HANDLER')) {
    http_response_code(404);
    exit;
}

require __DIR__ . '/uploader.php';
