<?php

namespace DevCarl\Controllers;

use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Common\Services\AuthHandler;
use DevCarl\Services\SiteContext;
use DevCarl\Models\View;
use DevCarl\Models\ContentItem;

class PageController extends Controller
{
    /**
     * Displays a page by rendering the corresponding view.
     *
     * @param object $myPage The page object to display.
     * @param bool $autoRender Whether to automatically render the view (default is true).
     */
    public function view($myPage, $autoRender = true)
    {
        if ($myPage === null) {
            UrlUtils::err404();
            return;
        }

        $siteContext = SiteContext::get();
        $siteContext->currentArticle = null;
        // The 404 page says so, also when its own address is asked.
        if ((string) ($myPage->page_model ?? '') === '404' && !headers_sent()) {
            http_response_code(404);
            header('Cache-Control: no-store');
        }

        // Set page view properties
        $myView = new View();
        $myView->name = (string) ($myPage->name ?? '');
        $myView->title = (string) ($myPage->title ?? '');
        $myView->subtitle = (string) ($myPage->subtitle ?? '');
        $myView->title_tag = trim((string) ($myPage->title_tag ?? '')) ?: (string) ($myPage->title ?? $myPage->name ?? PMS_SITE_TITLE);
        $myView->descr = trim((string) ($myPage->descr ?? '')) ?: $this->seoExcerpt((string) ($myPage->text ?? ''));
        $myView->robots = trim((string) ($myPage->robots ?? '')) ?: 'index,follow';
        $myView->keywords = (string) ($myPage->keywords ?? '');
        $myView->published_time = date('c', (int) $myPage->add_date);
        $myView->modified_time = date('c', (int) $myPage->edit_date);
        $myView->object = $myPage;
        $myView->type = 'page';

        $siteContext->view = $myView;

        $this->viewData = array_merge($this->viewData, [
            'siteContext' => $siteContext,
            'myPage' => $myPage,
            'myView' => $myView
        ]);
        $this->preparePopup($myPage);
        
        // Automatically render the page template
        if ($autoRender) {
            $this->render($myPage->getPageTemplate());
        }
    }

    /**
     * Displays an article within a page by rendering the article's view.
     *
     * @param object $myPage The page object containing the article.
     * @param object $myArticle The article object to display.
     * @param bool $autoRender Whether to automatically render the article view (default is true).
     */
    public function viewArticle($myPage, $myArticle, $autoRender = true)
    {
        if ($myPage === null || $myArticle === null) {
            UrlUtils::err404();
            return;
        }

        $siteContext = SiteContext::get();
        $siteContext->currentArticle = $myArticle;
        
        // Set article view properties
        $myView = new View();
        $myView->name = (string) ($myArticle->title ?? '');
        $myView->title = (string) ($myArticle->title ?? '');
        $myView->subtitle = (string) ($myArticle->subtitle ?? '');
        $articleSeoTitle = trim((string) ($myArticle->title_tag ?? ''));
        $pageSeoTitle = trim((string) ($myPage->title_tag ?? '')) ?: (string) ($myPage->title ?? '');
        $myView->title_tag = $articleSeoTitle ?: trim((string) ($myArticle->title ?? '') . ($pageSeoTitle !== '' ? ' - ' . $pageSeoTitle : ''));
        $articleDescription = trim((string) ($myArticle->descr ?? ''));
        $fallbackDescription = trim((string) ($myArticle->short_text ?? '')) ?: (string) ($myArticle->text ?? '');
        $myView->descr = $articleDescription ?: $this->seoExcerpt($fallbackDescription);
        $myView->robots = trim((string) ($myArticle->robots ?? '')) ?: 'index,follow';
        $myView->keywords = (string) ($myPage->keywords ?? '');
        $publishedTime = $myArticle->publish_date ?: $myArticle->add_date;
        $myView->published_time = date('c', (int) $publishedTime);
        $myView->modified_time = date('c', (int) $myArticle->edit_date);
        $myView->object = $myArticle;
        $myView->type = 'article';
        $myView->isArticle = true;

        $siteContext->view = $myView;
        
        $this->viewData = array_merge($this->viewData, [
            'siteContext' => $siteContext,
            'myPage' => $myPage,
            'myArticle' => $myArticle,
            'myView' => $myView,
            'prev_article' => $this->adjacentArticle($myPage->articles, $myArticle->id, -1),
            'next_article' => $this->adjacentArticle($myPage->articles, $myArticle->id, 1)
        ]);
        $this->preparePopup($myPage);
        
        // Automatically render the article template
        if ($autoRender) {
            $this->render($myPage->getArticleTemplate());
        }
    }

    /**
     * Displays an extension item resolved under a page. The view is the page's
     * article model, like an article.
     *
     * @param object $myPage The page containing the item.
     * @param ContentItem $myItem The item returned by the route resolver.
     * @param bool $autoRender Whether to automatically render the item view (default is true).
     */
    public function viewItem($myPage, ContentItem $myItem, $autoRender = true)
    {
        if ($myPage === null) {
            UrlUtils::err404();
            return;
        }

        $siteContext = SiteContext::get();
        $siteContext->currentArticle = null;
        $siteContext->currentItem = $myItem;

        $title = (string) ($myItem->title !== '' ? $myItem->title : $myItem->name);
        $myView = new View();
        $myView->name = (string) ($myItem->name !== '' ? $myItem->name : $title);
        $myView->title = $title;
        $myView->subtitle = (string) $myItem->subtitle;
        $pageSeoTitle = trim((string) ($myPage->title_tag ?? '')) ?: (string) ($myPage->title ?? '');
        $myView->title_tag = trim((string) $myItem->title_tag) ?: trim($title . ($pageSeoTitle !== '' ? ' - ' . $pageSeoTitle : ''));
        $myView->descr = trim((string) $myItem->descr) ?: $this->seoExcerpt((string) $myItem->text);
        $myView->robots = trim((string) $myItem->robots) ?: 'index,follow';
        $myView->keywords = (string) ($myPage->keywords ?? '');
        $myView->published_time = date('c', (int) $myItem->add_date);
        $myView->modified_time = date('c', (int) ($myItem->edit_date ?: $myItem->add_date));
        $myView->object = $myItem;
        $myView->type = $myItem->getContentType();
        $myView->isArticle = true;

        $siteContext->view = $myView;

        $this->viewData = array_merge($this->viewData, [
            'siteContext' => $siteContext,
            'myPage' => $myPage,
            'myItem' => $myItem,
            'myView' => $myView
        ]);
        $this->preparePopup($myPage);

        if ($autoRender) {
            $this->render($myPage->getArticleTemplate());
        }
    }

    /**
     * Compatibility hook for conditional content used by custom page
     * controllers and templates.
     */
    protected function parseConditionalShortcodes($content)
    {
        $isAuthenticated = AuthHandler::isAuthenticated();
        $userType = $_SESSION['user']['type'] ?? null;

        $content = preg_replace_callback(
            '/\[if_guest\](.*?)\[\/if_guest\]/is',
            function ($matches) use ($isAuthenticated) {
                return !$isAuthenticated ? $matches[1] : '';
            },
            $content
        );

        $content = preg_replace_callback(
            '/\[if_user\s+type="([^"]+)"\](.*?)\[\/if_user\]/is',
            function ($matches) use ($isAuthenticated, $userType) {
                if (!$isAuthenticated || empty($userType)) {
                    return '';
                }

                $allowedTypes = array_map('trim', explode(',', $matches[1]));
                return in_array($userType, $allowedTypes, true) ? $matches[2] : '';
            },
            $content
        );

        return $content;
    }

    private function preparePopup($myPage)
    {
        $popup = $myPage->findPopup();
        $popupId = (int) ($popup['id'] ?? 0);
        $sessionKey = 'popup_' . $popupId;

        if ($popupId <= 0 || isset($_SESSION[$sessionKey])) {
            $popup = null;
        } else {
            $_SESSION[$sessionKey] = 1;
        }

        $this->viewData['popup'] = $popup;
    }

    private function adjacentArticle(array $articles, $articleId, $direction)
    {
        $articleIds = array_map('strval', array_keys($articles));
        $index = array_search((string) $articleId, $articleIds, true);
        if ($index === false) {
            return null;
        }

        $targetIndex = $index + (int) $direction;
        $items = array_values($articles);
        return $items[$targetIndex] ?? null;
    }

    private function seoExcerpt($content, $length = 160)
    {
        $content = SiteContext::get()->getFormBuilderService()->stripShortcodes((string) $content);
        $text = html_entity_decode(strip_tags((string) $content), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        if (mb_strlen($text, 'UTF-8') <= $length) return $text;
        return rtrim(mb_substr($text, 0, $length - 1, 'UTF-8')) . '…';
    }
}
