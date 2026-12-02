<?php

namespace DevCarl\Admin\Modules\Page\Controllers;

use DevCarl\Admin\Controllers\ModuleController;
use DevCarl\Admin\Core\Helpers;
use DevCarl\Common\Services\Csrf;
use DevCarl\Common\Utils\HtmlUtils;
use PDO;

class PreviewController extends ModuleController
{
    /**
     * Render the latest saved version of a page without the public layout.
     */
    public function preview($action = '', $display = '')
    {
        if ($this->adminContext->noAccess) {
            Helpers::err404('Page not found');
        }

        $isPost = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        if ($isPost && !Csrf::verifyToken('post')) {
            http_response_code(403);
            exit('Invalid CSRF token');
        }

        $rawId = $isPost ? ($_POST['id'] ?? null) : ($_GET['id'] ?? null);
        $id = is_scalar($rawId) && ctype_digit((string) $rawId) ? (int) $rawId : 0;
        $rawLang = $isPost ? ($_POST['preview_lang'] ?? null) : ($_GET['lang'] ?? null);
        $lang = is_scalar($rawLang) && ctype_digit((string) $rawLang)
            ? (int) $rawLang
            : (int) PMS_DEFAULT_LANG;

        $postedField = 'page_text_' . $lang;
        $postedText = $isPost && is_string($_POST[$postedField] ?? null)
            ? $_POST[$postedField]
            : null;

        $page = null;
        if ($id > 0) {
            $stmt = $this->pms_db->prepare(
                'SELECT `id`, `lang`, `text` FROM `pm_page` WHERE `id` = :id AND `lang` = :lang LIMIT 1'
            );
            $stmt->execute([':id' => $id, ':lang' => $lang]);
            $page = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$page && $lang !== (int) PMS_DEFAULT_LANG) {
                $stmt->execute([':id' => $id, ':lang' => (int) PMS_DEFAULT_LANG]);
                $page = $stmt->fetch(PDO::FETCH_ASSOC);
            }
        }

        if ($postedText === null && !$page) {
            Helpers::err404('Page not found');
        }

        if (!headers_sent()) {
            header('Cache-Control: no-store, private');
            header('X-Robots-Tag: noindex, nofollow');
        }

        $preview = [
            'id' => $id,
            'lang' => $lang,
            'text' => HtmlUtils::sanitizeRichText($postedText ?? ($page['text'] ?? ''))
        ];

        require __DIR__ . '/../views/preview.php';
    }
}
