<?php

namespace DevCarl\Models;

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\DbUtils;
use DevCarl\Common\Utils\FileUtils;

class Page extends Content
{
    public $id;
    public $lang;
    public $name;
    public $title;
    public $subtitle;
    public $title_tag;
    public $alias;
    public $descr;
    public $robots;
    public $keywords;
    public $text;
    public $id_parent;
    public $page_model;
    public $article_model;
    public $home;
    public $checked;
    public $rank;
    public $add_date;
    public $edit_date;
    public $comment;
    public $rating;
    public $system;
    public $show_langs;
    public $hide_langs;
    public $path;

    public $articles = [];
    public $widgets = [];
    public $breadcrumbs = [];
    public $tags = [];

    public $featuredHomeArticles = [];
    public $singleFeaturedHomeArticle = [];
    public $articles_disp_ids = [];
    private $requestDataLoaded = false;

    /**
     * Loads page data based on the alias or home flag.
     *
     * @param string|null $alias The page alias.
     * @param bool $home Indicates if the page is the homepage.
     */
    public function loadPage($alias, $home = false)
    {
        $source = $home
            ? $this->siteContext->getHome()
            : $this->siteContext->getPageByAlias((string) $alias);

        if (!$source || (int) $source->checked !== 1) {
            return false;
        }

        foreach (get_object_vars($source) as $property => $value) {
            if (property_exists($this, $property) && $property !== 'requestDataLoaded') {
                $this->$property = $value;
            }
        }

        $this->prepareForRequest();
        return true;
    }

    /**
     * Load data used only by the current request.
     */
    public function prepareForRequest()
    {
        if ($this->requestDataLoaded) {
            return;
        }

        $this->articles = $this->siteContext->getArticlesByPageId($this->id);
        $this->loadWidgets();
        $this->loadBreadcrumbs();
        if ((int) $this->comment === 1) {
            $this->loadComments();
        }
        $this->requestDataLoaded = true;
    }

    /**
     * Loads the breadcrumbs for the current page based on the parent pages.
     */
    private function loadBreadcrumbs()
    {
        $this->breadcrumbs = array();
        $id_parent = $this->id_parent;
        $home = $this->siteContext->getHome();
        $homeId = $home ? (int) $home->id : 0;
        $visited = [];
        while (isset($this->siteContext->allPages[$id_parent]) && !isset($visited[$id_parent])) {
            $visited[$id_parent] = true;
            if ((int) $id_parent > 0 && (int) $id_parent !== $homeId) {
                $this->breadcrumbs[] = $id_parent;
                $id_parent = $this->siteContext->allPages[$id_parent]->id_parent;
            } else {
                break;
            }
        }
        $this->breadcrumbs = array_reverse($this->breadcrumbs);
    }

    /**
     * Populates the properties of the page with the provided data.
     *
     * @param array $pageData The data to populate the properties.
     */
    public function populateProperties($pageData)
    {
        foreach ($pageData as $key => $value) {
            if (property_exists($this, $key)) {
                $this->$key = $value;
            }
        }
    }

    /**
     * Retrieves featured home articles for the page.
     *
     * @return array The featured home articles.
     */
    public function getFeaturedHomeArticles($limit = 3)
    {
        if (empty($this->featuredHomeArticles)) {
            $this->featuredHomeArticles = $this->siteContext->getArticles([
                'home' => 1,
                'excluded_ids' => $this->articles_disp_ids,
                'checked' => 1,
                'lang' => PMS_LANG_ID,
                'limit' => $limit,
                'current_time' => time()
            ]);
            $this->articles_disp_ids = array_merge($this->articles_disp_ids, array_keys($this->featuredHomeArticles));
        }
        return $this->featuredHomeArticles;
    }

    /**
     * Retrieves a single featured home article for the page.
     *
     * @return array The single featured home article.
     */
    public function getSingleFeaturedHomeArticle()
    {
        $this->singleFeaturedHomeArticle = $this->siteContext->getArticles([
            'home' => 1,
            'excluded_ids' => $this->articles_disp_ids,
            'limit' => 1
        ]);
        $this->articles_disp_ids = array_merge($this->articles_disp_ids, array_keys($this->singleFeaturedHomeArticle));

        return $this->singleFeaturedHomeArticle;
    }

    /**
     * Retrieves the slides associated with the page.
     *
     * @return array The list of slides.
     */
    public function getSlides()
    {
        $slides = [];
        $trashExclusion = DbUtils::dbTrashExclusion($this->pms_db, 'slide', 's');

        $result_slide = $this->pms_db->prepare(
            'SELECT
                s.id AS slide_id,
                s.legend,
                s.url AS video,
                f.id AS file_id,
                f.file
            FROM pm_slide s
            LEFT JOIN pm_slide_file f
                ON s.id = f.id_item
                AND f.checked = 1
                AND f.lang = :lang_f
                AND f.type = \'image\'
            WHERE
                s.id_page = :id_page
                AND s.checked = 1
                AND s.lang = :lang_s'
            . ($trashExclusion !== '' ? ' AND ' . $trashExclusion : '') . '
            ORDER BY s.rank, f.rank'
        );
        
        $result_slide->execute([
            'id_page' => $this->id,
            'lang_f'  => $this->lang,
            'lang_s'  => $this->lang
        ]);

        if ($result_slide !== false) {
            foreach ($result_slide as $row) {
                // Each size is exposed only if its file exists, so that the
                // front falls back to the big image instead of a 404.
                $sizes = ['big' => '', 'medium' => '', 'small' => ''];
                $filename = basename(trim((string) ($row['file'] ?? '')));

                if (!empty($row['file_id']) && $filename !== '') {
                    foreach (array_keys($sizes) as $size) {
                        $preferredPath = FileUtils::preferredImagePath(
                            SYSBASE . 'public/medias/slide/' . $size . '/' . (int) $row['file_id'] . '/' . $filename
                        );
                        if (is_file($preferredPath)) {
                            $sizes[$size] = FileUtils::publicFileUrl($preferredPath);
                        }
                    }
                }
                $video = trim((string) ($row['video'] ?? ''));
                if ($sizes['big'] !== '' || $video !== '') {
                    $slides[] = [
                        'path'   => $sizes['big'],
                        'path_medium' => $sizes['big'] !== '' ? $sizes['medium'] : '',
                        'path_small' => $sizes['big'] !== '' ? $sizes['small'] : '',
                        'legend' => HtmlUtils::sanitizeRichText($row['legend'] ?? ''),
                        'video' => $video
                    ];
                }
            }
        }
        return $slides;
    }

    /**
     * Retrieves the popup information for the page if it exists.
     *
     * @return array|null The popup data or null if no popup is found.
     */
    public function findPopup()
    {
        $trashExclusion = DbUtils::dbTrashExclusion($this->pms_db, 'popup', 'pm_popup');
        $result_popup = $this->pms_db->prepare('SELECT id, content, background FROM pm_popup
                                                WHERE lang = :lang
                                                    AND checked = 1 
                                                    AND (publish_date IS NULL OR publish_date <= :now_publish)
                                                    AND (unpublish_date IS NULL OR unpublish_date > :now_unpublish)
                                                    AND (allpages = 1 OR pages REGEXP :regid)'
                                                . ($trashExclusion !== '' ? ' AND ' . $trashExclusion : '') . '
                                                ORDER BY id DESC
                                                LIMIT 1');

        $result_popup->execute([
            'regid' => '(^|,)' . (int) $this->id . '(,|$)',
            'lang' => (int) $this->lang,
            'now_publish' => time(),
            'now_unpublish' => time()
        ]);

        if ($result_popup !== false && ($row = $result_popup->fetch())) {
            $row['content'] = HtmlUtils::sanitizeRichText($row['content'] ?? '');
            return $row;
        }
        return null;
    }

    /**
     * Backward-compatible popup accessor for custom templates. New rendering
     * flows prepare the popup in PageController so session state stays outside
     * the view.
     *
     * @return array|null
     */
    public function getPopup()
    {
        $popup = $this->findPopup();
        $popupId = (int) ($popup['id'] ?? 0);
        if ($popupId <= 0 || isset($_SESSION['popup_' . $popupId])) {
            return null;
        }

        $_SESSION['popup_' . $popupId] = 1;
        return $popup;
    }

    /**
     * Gets the template for the articles.
     *
     * @return string The template name for the articles.
     */
    public function getArticleTemplate()
    {
        return $this->article_model;
    }

    /**
     * Gets the template for the page.
     *
     * @return string The template name for the page.
     */
    public function getPageTemplate()
    {
        return $this->page_model;
    }

    /**
     * Loads the widgets associated with the page using WidgetService.
     */
    public function loadWidgets()
    {
        $widgetService = $this->siteContext->getWidgetService();
        $this->widgets = $widgetService->loadWidgets($this->id, $this->lang);
    }

    /**
     * Renders the widgets in the specified position using WidgetService.
     *
     * @param string $position The position of the widgets.
     */
    /**
     * Whether a slot of the page shows a widget, of a type when one is named.
     *
     * @param string $position
     * @param string $type
     * @return bool
     */
    public function hasWidget($position, $type = '')
    {
        foreach ($this->widgets[$position] ?? [] as $widget) {
            if ($type === '' || (is_object($widget) && $widget->type === $type)) {
                return true;
            }
        }

        return false;
    }

    public function renderWidgets($position)
    {
        $widgetService = $this->siteContext->getWidgetService();
        $widgetService->renderWidgets($this->widgets, $position);
    }
}
