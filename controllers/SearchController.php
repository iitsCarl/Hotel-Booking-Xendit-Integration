<?php

namespace DevCarl\Controllers;

use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Services\SearchService;
use DevCarl\Services\SiteContext;

/**
 * The search page (model "search"): the query of its form or of the search of
 * the header (q), and the pages and articles of the language that answer it.
 */
class SearchController extends PageController
{
    public function view($myPage, $autoRender = true)
    {
        parent::view($myPage, false);

        // A header of a theme written for an earlier version posts its field global-search.
        $query = SearchService::query($_GET['q'] ?? $_POST['global-search'] ?? '');
        $siteContext = SiteContext::get();
        // The articles with an address of their own, as the sitemap lists them: not those of the home page, nor
        // the links to another site.
        $articles = array_filter($siteContext->getArticles(), static function ($article) use ($siteContext): bool {
            $page = $siteContext->allPages[(int) $article->id_page] ?? null;
            return $page !== null && (int) $page->home !== 1 && trim((string) ($article->url ?? '')) === '';
        });
        // The pages of an extension that was disabled answer 404: they are not offered.
        $pages = array_filter($siteContext->allPages, static function ($page): bool {
            return UrlUtils::servesPageModel((string) ($page->page_model ?? ''));
        });
        $results = $query !== '' ? SearchService::search($query, $pages, $articles) : [];
        if (isset($this->viewData['myView'])) {
            // A page of results is never a page of the index.
            $this->viewData['myView']->robots = 'noindex,follow';
        }

        $this->viewData = array_merge($this->viewData, [
            'searchQuery' => $query,
            'searchResults' => $results
        ]);

        if ($autoRender) {
            $this->render($myPage->getPageTemplate());
        }
    }
}
