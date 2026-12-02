<?php

namespace DevCarl\Services;

use DevCarl\Models\NavItem;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Common\Utils\DbUtils;
use \PDO;

class MenuService
{
    protected $pms_db;
    protected $siteContext;
    /** @var array<string,bool> Page model => whether the site serves it. */
    private $servedModels = [];

    public function __construct($db, $siteContext)
    {
        $this->pms_db = $db;
        $this->siteContext = $siteContext;
    }

    /**
     * Retrieves all navigation items.
     *
     * @return array List of navigation items grouped by 'main' and 'footer'.
     */
    public function getAllNavItems()
    {
        $navItems = [
            'main' => [],
            'footer' => []
        ];

        $trashExclusion = DbUtils::dbTrashExclusion($this->pms_db, 'menu', 'pm_menu');
        $query = 'SELECT id, name, title, id_parent, item_type, id_item, url, main, footer
                  FROM pm_menu
                  WHERE checked = 1 AND lang = :lang'
                  . ($trashExclusion !== '' ? ' AND ' . $trashExclusion : '') . '
                  ORDER BY `rank`, id';
        $stmt = $this->pms_db->prepare($query);
        $stmt->execute(['lang' => PMS_LANG_ID]);
    
        $result = $stmt->fetchAll();
        if ($result !== false) {
            foreach ($result as $row) {
                if ($this->isValidNavItem($row)) {
                    
                    $navItem = new NavItem($this->pms_db, $this->siteContext);
                    $navItem->populateProperties($row);

                    $href = $navItem->getNavUrl();
                    $navItem->href = $href;
    
                    // Set the target based on the URL
                    $hrefHost = parse_url($href, PHP_URL_HOST);
                    $siteHost = parse_url(UrlUtils::getUrl(true), PHP_URL_HOST);
                    $target = $hrefHost ? '_blank' : '_self';
                    if ($hrefHost && $siteHost && strcasecmp($hrefHost, $siteHost) === 0) {
                        $target = '_self';
                    }
                    $navItem->target = $target;
    
                    // Group navigation items by 'main' and 'footer'
                    if ($navItem->main == 1) $navItems['main'][$navItem->id] = $navItem;
                    if ($navItem->footer == 1) $navItems['footer'][$navItem->id] = $navItem;
                }
            }
        }

        return $navItems;
    }

    /**
     * Validates if a navigation item is valid based on its type and availability:
     * a page published, whose model the site serves (not the page of an extension
     * that was disabled, which answers 404).
     *
     * @param array $row The navigation item data.
     * @return bool True if valid, otherwise false.
     */
    private function isValidNavItem($row)
    {
        if ($row['item_type'] == 'page') {

            $page = $this->siteContext->getPage($row['id_item']);
            if ($page === null || $page->checked != 1) {
                return false;
            }
            $model = (string) ($page->page_model ?? '');
            if (!isset($this->servedModels[$model])) {
                $this->servedModels[$model] = UrlUtils::servesPageModel($model);
            }

            return $this->servedModels[$model];
        }

        if ($row['item_type'] == 'article') {
            $article = $this->siteContext->getArticle($row['id_item']);
            return $article !== null;
        }

        return in_array($row['item_type'], ['url', 'none']);
    }

    /**
     * Loads all social links from the database.
     *
     * @return array List of social links.
     */
    public function getAllSocials()
    {
        $trashExclusion = DbUtils::dbTrashExclusion($this->pms_db, 'social', 'pm_social');
        $query = 'SELECT id, type, url, `rank` FROM pm_social WHERE checked = 1'
            . ($trashExclusion !== '' ? ' AND ' . $trashExclusion : '')
            . ' ORDER BY `rank`, id';
        $stmt = $this->pms_db->query($query);
        return $stmt === false ? [] : $stmt->fetchAll(PDO::FETCH_ASSOC);
    }


    /**
     * Retrieve all navigation items for a given menu type.
     *
     * @param string $menuType The type of menu (e.g., 'main', 'footer').
     * @return array List of NavItem objects.
     */
    public function getMenuItems($menuType)
    {
        if (!in_array($menuType, ['main', 'footer'], true)) {
            return [];
        }

        $allNavItems = $this->getAllNavItems();
        return array_values($allNavItems[$menuType]);
    }

    /**
     * Get top-level navigation items for a specific menu.
     *
     * @param string $menuType The type of the menu (e.g., 'main', 'footer').
     * @param array $allNavItems The full array of navigation items.
     * 
     * @return array List of top-level NavItem objects.
     */
    public function getTopLevelNavItems($menuType, array $allNavItems)
    {
        $topLevelItems = [];
        $homePage = $this->getHomePage();
        $homeId = $homePage ? (int) $homePage->id : 0;

        if (isset($allNavItems[$menuType])) {
            foreach ($allNavItems[$menuType] as $navItem) {
                // Check if the item is a top-level item (no parent or parent is the home page)
                if (empty($navItem->id_parent) || (
                    isset($allNavItems[$menuType][$navItem->id_parent])
                    && $homeId > 0
                    && (int) $allNavItems[$menuType][$navItem->id_parent]->id_item === $homeId
                )) {
                    $topLevelItems[] = $navItem;
                }
            }
        }

        return $topLevelItems;
    }

    /**
     * Retrieves the home page as a navigation item.
     *
     * @return NavItem|null The home page navigation item or null if not found.
     */
    public function getHomePage()
    {
        foreach ($this->siteContext->allPages as $page) {
            if ($page->home == 1) return $page;
        }
        return null;
    }
}
