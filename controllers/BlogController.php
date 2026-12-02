<?php

namespace DevCarl\Controllers;

use DevCarl\Services\SiteContext;

class BlogController extends PageController
{
    public function view($myPage, $autoRender = true)
    {
        parent::view($myPage, false);

        $month = $this->queryInt('month', 0);
        $year = $this->queryInt('year', 0);
        $tag = $this->queryInt('tag', 0);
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

        if ($tag !== null) {
            $tagExists = false;
            foreach ((array) ($myPage->tags ?? []) as $pageTag) {
                if ((int) ($pageTag['id'] ?? 0) === $tag) {
                    $tagExists = true;
                    break;
                }
            }
            if (!$tagExists) {
                $tag = null;
            }
        }

        $siteContext = SiteContext::get();
        $articles = $siteContext->getArticles([
            'id_page' => $myPage->id,
            'start_date' => $startMonth,
            'end_date' => $endMonth,
            'tag' => $tag,
            'sort' => 'latest'
        ]);
        $lazyVariables = http_build_query(array_filter([
            'page' => (int) $myPage->id,
            'month' => $month ?: null,
            'year' => $year ?: null,
            'tag' => $tag
        ], static function ($value) {
            return $value !== null;
        }));
        $canonicalQuery = array_filter([
            'month' => $month ?: null,
            'year' => $year ?: null,
            'tag' => $tag
        ], static function ($value) {
            return $value !== null;
        });
        if ($canonicalQuery !== [] && isset($this->viewData['myView'])) {
            // Month and tag archives only re-list articles that are indexed
            // on their own URLs: keep them crawlable but out of the index.
            $this->viewData['myView']->robots = 'noindex,follow';
        }

        $this->viewData = array_merge($this->viewData, [
            'start_month' => $startMonth,
            'end_month' => $endMonth,
            'month' => $month,
            'year' => $year,
            'tag' => $tag,
            'articles' => $articles,
            'lazyVariables' => $lazyVariables,
            'canonicalQuery' => $canonicalQuery
        ]);

        if ($autoRender) {
            $this->render($myPage->getPageTemplate());
        }
    }

    private function queryInt($name, $default)
    {
        $value = $_GET[$name] ?? null;
        return is_string($value) && ctype_digit($value) ? (int) $value : $default;
    }
}
