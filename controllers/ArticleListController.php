<?php

namespace DevCarl\Controllers;

use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Services\SiteContext;

class ArticleListController extends Controller
{
    public function grid()
    {
        $page = $this->postInt('offset', 1, 1, 10000);
        $limit = $this->postInt('limit', 9, 1, 50);
        $pageId = $this->postInt('page', 0);
        $articleId = $this->postInt('article', 0);
        $excludedIds = $this->postIntList('excluded_ids');
        if ($articleId > 0) {
            $excludedIds[] = $articleId;
        }

        $siteContext = SiteContext::get();
        $articles = $pageId > 0 ? $siteContext->getArticles([
            'id_page' => $pageId,
            'excluded_ids' => array_values(array_unique($excludedIds)),
            'limit' => $limit,
            'offset' => ($page - 1) * $limit
        ]) : [];

        $html = $this->renderPartial('partials/get_articles', [
            'articles' => $articles,
            'grid' => $this->postInt('grid', 4, 1, 12)
        ]);

        $this->respondWithHtml($html);
    }

    public function blog()
    {
        $requestedGrid = $this->postInt('grid', 1);
        $page = $this->postInt('offset', 1, 1, 10000);
        $limit = $this->postInt('limit', 5, 1, 50);
        $pageId = $this->postInt('page', 0);
        $articleId = $this->postInt('article', 0);
        $month = $this->postInt('month', 0);
        $year = $this->postInt('year', 0);
        $tag = $this->postInt('tag', 0);
        $tag = $tag > 0 ? $tag : null;

        $startMonth = null;
        $endMonth = null;
        if ($month >= 1 && $month <= 12 && $year >= 1970 && $year <= 2100) {
            $startMonth = mktime(0, 0, 0, $month, 1, $year);
            $endMonth = mktime(23, 59, 59, $month, (int) date('t', $startMonth), $year);
        } else {
            $month = 0;
            $year = 0;
        }

        $siteContext = SiteContext::get();
        $articles = $pageId > 0 ? $siteContext->getArticles([
            'id_page' => $pageId,
            'excluded_ids' => $articleId > 0 ? [$articleId] : [],
            'limit' => $limit,
            'start_date' => $startMonth,
            'end_date' => $endMonth,
            'tag' => $tag,
            'offset' => ($page - 1) * $limit,
            'sort' => 'latest'
        ]) : [];

        $html = $this->renderPartial('partials/get_articles_blog', [
            'articles' => $articles,
            'gridColumns' => max(1, min(12, (int) ceil(12 / max(1, $requestedGrid)))),
            'siteContext' => $siteContext
        ]);

        $this->respondWithHtml($html);
    }

    private function postInt($name, $default, $minimum = null, $maximum = null)
    {
        $rawValue = $_POST[$name] ?? null;
        if (!is_string($rawValue) || !ctype_digit($rawValue)) {
            return $default;
        }

        $value = (int) $rawValue;
        if ($minimum !== null) {
            $value = max((int) $minimum, $value);
        }
        if ($maximum !== null) {
            $value = min((int) $maximum, $value);
        }

        return $value;
    }

    private function postIntList($name)
    {
        $rawValue = $_POST[$name] ?? '';
        if (!is_string($rawValue) || strlen($rawValue) > 2000) {
            return [];
        }

        $values = [];
        foreach (explode(',', $rawValue) as $value) {
            if ($value !== '' && ctype_digit($value)) {
                $id = (int) $value;
                if ($id > 0) {
                    $values[$id] = $id;
                }
            }
        }

        return array_values($values);
    }

    private function renderPartial($view, array $data)
    {
        extract($data, EXTR_SKIP);
        ob_start();
        require UrlUtils::getFromTemplate('views/' . $view . '.php', false);

        return (string) ob_get_clean();
    }

    private function respondWithHtml($html)
    {
        if (isset($_POST['ajax']) && (int) $_POST['ajax'] === 1) {
            echo json_encode(
                ['html' => $html],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
            return;
        }

        echo $html;
    }
}
