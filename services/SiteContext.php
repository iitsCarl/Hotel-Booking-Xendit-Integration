<?php

namespace DevCarl\Services;

use DevCarl\Services\PageService;
use DevCarl\Services\ArticleService;
use DevCarl\Services\MenuService;
use DevCarl\Services\WidgetService;
use DevCarl\Common\Models\LangManager;
use DevCarl\Common\Utils\DbUtils;
use DevCarl\Common\Utils\StrUtils;

class SiteContext
{
    private static $instance = null;

    protected $pms_db;
    protected $pageService;
    protected $articleService;
    protected $menuService;
    protected $formBuilderService;
    protected $widgetService;
    protected $commentService;
    protected $langManager;

    public $currentPage;
    public $currentArticle;
    /** @var \DevCarl\Models\ContentItem|null Extension item displayed under the current page. */
    public $currentItem;
    public $view;
    public $mainMenu;
    public $footerMenu;
    public $allPages = [];
    public $allArticles = [];
    public $allNavItems = [];
    public $navChildren = ['main' => [], 'footer' => []];
    public $parents = [];
    public $childrenByParentId = [];
    public $texts = [];
    public $socials = [];
    public $langs = [];
    public $languages = [];
    public $currencies = [];
    private $alternatePaths = null;

    /**
     * Constructor to initialize the SiteContext instance with all necessary services.
     *
     * @param Database $db The database connection object.
     */
    private function __construct($db, $langManager = null, $currencies = null)
    {
        $this->pms_db = $db;

        $this->pageService = new PageService($this->pms_db, $this);
        $this->articleService = new ArticleService($this->pms_db, $this);
        $this->menuService = new MenuService($this->pms_db, $this);
        $this->formBuilderService = new FormBuilderService($this->pms_db, $this);
        $this->widgetService = new WidgetService($this->pms_db, $this);
        $this->langManager = $langManager instanceof LangManager
            ? $langManager
            : new LangManager($this->pms_db);
        $this->commentService = new CommentService($this->pms_db);

        $this->loadTexts();
        $this->loadCurrencies($currencies);
        $this->loadSocials();
        $this->loadAllPages();
        $this->loadAllArticles();
        $this->loadAllNavItems();
        $this->mainMenu = $this->menuService->getTopLevelNavItems('main', $this->allNavItems);
        $this->footerMenu = $this->menuService->getTopLevelNavItems('footer', $this->allNavItems);
        $this->languages = (PMS_LANG_ENABLED) ? $this->langManager->getLanguagesWithImages() : [['id' => 0, 'title' => '', 'image' => '']];
    }

    /**
     * Singleton method to get the instance of SiteContext.
     *
     * @param Database $db The database connection object (required for the first call).
     * 
     * @return SiteContext The instance of SiteContext.
     * @throws \Exception if the database connection is not provided for the first instance.
     */
    public static function get($db = null, $langManager = null, $currencies = null)
    {
        if (self::$instance === null) {
            if ($db === null) {
                throw new \Exception("Database connection is required for the first instance of SiteContext.");
            }
            self::$instance = new self($db, $langManager, $currencies);
        }
        return self::$instance;
    }

    /**
     * Loads all the pages using PageService.
     */
    private function loadAllPages()
    {
        $result = $this->pageService->getAllPages();
        
        $this->allPages = $result['pages'];
        $this->childrenByParentId = $result['children'];
        // Backwards-compatible alias for custom templates.
        $this->parents = $this->childrenByParentId;
    }

    /**
     * Loads all the articles using ArticleService.
     */
    private function loadAllArticles()
    {
        $this->allArticles = $this->articleService->getAllArticles(array_keys($this->allPages), $this->allPages);

        $tagsByPage = [];
        foreach ($this->allArticles as $article) {
            foreach ($article->tags_values as $tag) {
                $tagsByPage[(int) $article->id_page][(int) $tag['id']] = $tag;
            }
        }
        foreach ($tagsByPage as $pageId => $tags) {
            if (isset($this->allPages[$pageId])) {
                $this->allPages[$pageId]->tags = array_values($tags);
            }
        }
    }

    /**
     * Loads all navigation items using MenuService.
     */
    private function loadAllNavItems()
    {
        $this->allNavItems = $this->menuService->getAllNavItems();
        foreach (['main', 'footer'] as $menuType) {
            foreach ($this->allNavItems[$menuType] ?? [] as $navItem) {
                $parentId = (int) ($navItem->id_parent ?? 0);
                if ($parentId > 0) {
                    $this->navChildren[$menuType][$parentId][] = $navItem;
                }
            }
        }
    }

    /**
     * Loads the texts from the database.
     */
    private function loadTexts()
    {
        $trashExclusion = DbUtils::dbTrashExclusion($this->pms_db, 'text', 'pm_text');
        $stmt = $this->pms_db->prepare(
            'SELECT name, value FROM pm_text WHERE lang = :lang'
            . ($trashExclusion !== '' ? ' AND ' . $trashExclusion : '')
        );
        $this->texts = [];
        if (!$stmt->execute([':lang' => (int) PMS_LANG_ID])) {
            return;
        }
        foreach ($stmt as $row) {
            $name = (string) ($row['name'] ?? '');
            if (preg_match('/^[A-Z][A-Z0-9_]{0,49}$/', $name)) {
                $this->texts[$name] = (string) ($row['value'] ?? '');
            }
        }
    }

    /**
     * Loads the currencies from the database.
     */
    private function loadCurrencies($currencies = null)
    {
        if (is_array($currencies)) {
            $this->currencies = array_values($currencies);
            return;
        }

        $trashExclusion = DbUtils::dbTrashExclusion($this->pms_db, 'currency', 'pm_currency');
        $stmt = $this->pms_db->query(
            'SELECT id, code, sign, `main`, `rank` FROM pm_currency'
            . ($trashExclusion !== '' ? ' WHERE ' . $trashExclusion : '')
            . ' ORDER BY `rank`, id'
        );
        $this->currencies = $stmt ? $stmt->fetchAll(\PDO::FETCH_ASSOC) : [];
    }

    /**
     * Loads the social links from the database.
     */
    private function loadSocials()
    {
        $this->socials = $this->menuService->getAllSocials();
    }

    /**
     * Text of the site, else the default for the language of the page, else
     * the English one: for the texts a theme needs before the site defines
     * them in the Texts module.
     *
     * @param array<string,string> $defaults Default by language tag ('fr', 'en'…).
     */
    public function text(string $name, array $defaults = []): string
    {
        return self::pickText($this->texts, $name, $defaults, defined('PMS_LANG_TAG') ? (string) PMS_LANG_TAG : '');
    }

    /**
     * @param array<string,string> $texts Texts of the site.
     * @param array<string,string> $defaults Default by language tag.
     */
    public static function pickText(array $texts, string $name, array $defaults, string $langTag): string
    {
        if (($texts[$name] ?? '') !== '') {
            return (string) $texts[$name];
        }
        $tag = strtolower(substr($langTag, 0, 2));

        return (string) ($defaults[$tag] ?? $defaults['en'] ?? '');
    }

    /**
     * Path of the first page using a page model in the language of the page
     * (the privacy policy: "privacy"), or an empty string.
     */
    public function pagePath(string $pageModel): string
    {
        foreach ($this->allPages as $page) {
            if ((string) ($page->page_model ?? '') === $pageModel && (string) ($page->path ?? '') !== '') {
                return (string) $page->path;
            }
        }

        return '';
    }

    /**
     * Returns a page based on its ID or alias.
     *
     * @param int|string $identifier
     * @return Page|null
     */
    public function getPage($identifier)
    {
        return $this->pageService->getPage($identifier);
    }

    /**
     * Returns the page of an alias, a number included ("404").
     *
     * @return Page|null
     */
    public function getPageByAlias(string $alias)
    {
        return $this->pageService->getPageByAlias($alias);
    }

    /**
     * Returns an article based on its ID or alias.
     *
     * @param int|string $identifier
     * @return Article|null
     */
    public function getArticle($identifier)
    {
        return $this->articleService->getArticle($identifier);
    }

    /**
     * Returns an article based on its alias.
     *
     * @param string $alias
     * @return Article|null
     */
    public function getArticleByAlias($alias, $pageId = null)
    {
        return $this->articleService->getArticleByAlias($alias, $pageId);
    }

    /**
     * Retrieves all articles by page ID.
     *
     * @param int $pageId
     * @return array
     */
    public function getArticlesByPageId($pageId)
    {
        return $this->articleService->getArticlesByPageId($pageId);
    }

    /**
     * Returns the home page.
     *
     * @return Page|null
     */
    public function getHome()
    {
        return $this->pageService->getHomePage();
    }

    /**
     * Local paths of the current page or article in every language where a
     * published translation exists, keyed by language tag in language order.
     * Empty on monolingual sites.
     *
     * @return array<string, string>
     */
    public function getAlternatePaths()
    {
        if ($this->alternatePaths !== null) {
            return $this->alternatePaths;
        }

        $this->alternatePaths = [];
        $languages = $this->langManager->languages ?? [];
        if (!PMS_LANG_ENABLED || count($languages) < 2 || !$this->currentPage) {
            return $this->alternatePaths;
        }

        $translations = $this->currentArticle
            ? $this->articleService->getTranslations((int) $this->currentArticle->id)
            : $this->pageService->getTranslations((int) $this->currentPage->id);
        $itemAliases = $this->currentItem ? $this->currentItem->getTranslatedAliases() : [];
        $root = rtrim(DOCBASE, '/') . '/';

        foreach ($languages as $tag => $language) {
            $langId = (int) ($language['lang_id'] ?? 0);
            $translation = $translations[$langId] ?? null;
            if ($translation === null) {
                continue;
            }

            $languageRoot = $root . rawurlencode((string) $tag);
            if ($this->currentItem) {
                $itemAlias = trim((string) ($itemAliases[$langId] ?? ''));
                if ($translation['alias'] === '' || $itemAlias === '') {
                    continue;
                }
                $path = $languageRoot . '/' . $translation['alias'] . '/' . rawurlencode($itemAlias);
            } elseif ($this->currentArticle) {
                $pageAlias = StrUtils::textFormat($translation['page_alias']);
                if ($pageAlias === '' || $translation['alias'] === '') {
                    continue;
                }
                $path = $languageRoot . '/' . $pageAlias . '/' . rawurlencode($translation['alias']);
            } elseif ($translation['home']) {
                $path = $languageRoot;
            } elseif ($translation['alias'] !== '') {
                $path = $languageRoot . '/' . $translation['alias'];
            } else {
                continue;
            }

            $this->alternatePaths[(string) $tag] = $path;
        }

        // A lone self-reference carries no information.
        if (count($this->alternatePaths) < 2) {
            $this->alternatePaths = [];
        }

        return $this->alternatePaths;
    }

    /**
     * Retrieves the top-level page ID from the current page hierarchy.
     *
     * @return int The top-level page ID.
     */
    public function getTopPageId()
    {
        return $this->pageService->getTopPageId($this->currentPage->id ?? null);
    }

    /**
     * Retrieves filtered articles based on various options.
     */
    public function getArticles($options = [])
    {
        return $this->articleService->getFilteredArticles($options);
    }

    /**
     * Filters articles by a specific month range.
     *
     * @param array $articles
     * @param int|null $startMonth
     * @param int|null $endMonth
     * @return array
     */
    public function filterArticlesByMonth($articles, $startMonth = null, $endMonth = null)
    {
        return $this->articleService->filterArticlesByMonth($articles, $startMonth, $endMonth);
    }

    /**
     * Get the number of articles per month for the current page.
     *
     * @return array Associative array. Keys are the timestamps for the first day of each month
     *               and the values are the count of articles for that month.
     */
    public function getArticlesCountByMonth()
    {
        return $this->articleService->getArticlesCountByMonth($this->currentPage->id);
    }

    /**
     * Get the WidgetService instance.
     *
     * @return WidgetService
     */
    public function getWidgetService()
    {
        return $this->widgetService;
    }

    /**
     * Get the generic front form builder.
     *
     * @return FormBuilderService
     */
    public function getFormBuilderService()
    {
        return $this->formBuilderService;
    }

    /**
     * Database connection of the site, for the helpers of an extension that
     * have no controller at hand, such as a view helper that converts prices.
     */
    public function getDb()
    {
        return $this->pms_db;
    }

    /**
     * Get the CommentService instance.
     *
     * @return CommentService
     */
    public function getCommentService()
    {
        return $this->commentService;
    }

    /**
     * Get the MenuService instance.
     *
     * @return MenuService
     */
    public function getMenuService()
    {
        return $this->menuService;
    }
}
