<?php

use DevCarl\Admin\Services\SeoService;
use DevCarl\Common\Services\RateLimiter;

if (!defined('PMS_ROUTED_HANDLER')) {
    http_response_code(404);
    exit;
}

try {
    $module = defined('PMS_HANDLER_MODULE') ? PMS_HANDLER_MODULE : '';
    if (!in_array($module, ['page', 'article'], true)) throw new InvalidArgumentException('Unsupported SEO module.');
    $rateKey = 'seo-check:' . (int) ($_SESSION['user']['id'] ?? 0);
    if (RateLimiter::tooManyAttempts($rateKey, 600, 3600)) throw new RuntimeException('SEO check rate limit exceeded.');

    $values = [
        'title' => mb_substr((string) ($_POST['title'] ?? ''), 0, 500, 'UTF-8'),
        'name' => mb_substr((string) ($_POST['name'] ?? ''), 0, 500, 'UTF-8'),
        'title_tag' => mb_substr((string) ($_POST['title_tag'] ?? ''), 0, 500, 'UTF-8'),
        'alias' => mb_substr((string) ($_POST['alias'] ?? ''), 0, 250, 'UTF-8'),
        'descr' => mb_substr((string) ($_POST['descr'] ?? ''), 0, 5000, 'UTF-8'),
        'short_text' => mb_substr((string) ($_POST['short_text'] ?? ''), 0, 5000, 'UTF-8'),
        'text' => mb_substr((string) ($_POST['text'] ?? ''), 0, 20000, 'UTF-8'),
        'url' => mb_substr((string) ($_POST['url'] ?? ''), 0, 1000, 'UTF-8'),
        'id_page' => max(0, (int) ($_POST['id_page'] ?? 0))
    ];
    $result = (new SeoService($this->pms_db))->check(
        $module,
        max(0, (int) ($_POST['item_id'] ?? 0)),
        max(0, (int) ($_POST['language_id'] ?? 0)),
        $values
    );
    RateLimiter::hit($rateKey, 3600);
    echo json_encode($result);
} catch (Throwable $exception) {
    http_response_code($exception instanceof InvalidArgumentException ? 400 : 500);
    echo json_encode(['error' => ['message' => $exception->getMessage()]]);
}
