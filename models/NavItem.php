<?php

namespace DevCarl\Models;

use DevCarl\Common\Utils\HtmlUtils;

class NavItem
{
    protected $pms_db;

    public $id;
    public $title;
    public $name;
    public $alias;
    public $url;
    public $target;
    public $position;
    public $parent_id;
    public $item_type;
    public $page_id;
    public $id_parent;
    public $id_item;
    public $href;
    public $main;
    public $footer;
    public $siteContext;

    /**
     * Constructor to initialize the navigation item.
     *
     * @param Database $db The database connection object.
     */
    public function __construct($db, $siteContext)
    {
        $this->pms_db = $db;
        $this->siteContext = $siteContext;
    }

    /**
     * Populate the properties of the NavItem with data.
     *
     * @param array $data The data to populate the properties.
     */
    public function populateProperties($data)
    {
        foreach ($data as $key => $value) {
            if (property_exists($this, $key)) {
                $this->$key = $value;
            }
        }
    }

    /**
     * Retrieves the URL for the navigation item based on its type.
     *
     * @return string The URL of the navigation item.
     */
    public function getNavUrl()
    {
        if ($this->item_type == 'page') {
            $page = $this->siteContext->getPage($this->id_item);
            return $page ? $page->path : '#';
        } elseif ($this->item_type == 'article') {
            $article = $this->siteContext->getArticle($this->id_item);
            return $article ? $article->path : '#';
        } elseif ($this->item_type == 'url') {
            return HtmlUtils::sanitizeUrl($this->url);
        } else {
            return '#';
        }
    }

    /**
     * Displays the submenu items under the current navigation item.
     *
     * This method echoes HTML for displaying submenus recursively.
     */
    public function displaySubMenu(array $visited = [], $depth = 0)
    {
        $id = (int) $this->id;
        if ($depth >= 20 || isset($visited[$id])) {
            return;
        }
        $visited[$id] = true;
        $subMenus = $this->getSubMenus();

        if (!empty($subMenus)) {
            echo '<ul class="sub-menu">';
            foreach ($subMenus as $nav) {
                if (isset($visited[(int) $nav->id])) {
                    continue;
                }
                $hasChildNav = $nav->hasChildNav($visited);
                echo '<li>';
                $target = $nav->target === '_blank' ? ' target="_blank" rel="noopener noreferrer"' : '';
                echo '<a href="' . HtmlUtils::url($nav->href) . '" title="' . HtmlUtils::escape($nav->title) . '"' . $target . '>' . HtmlUtils::escape($nav->name);
                if ($hasChildNav) echo ' <i class="fa-light fa-plus fa-fw"></i>';
                echo '</a>';
                if ($hasChildNav) $nav->displaySubMenu($visited, $depth + 1);
                echo '</li>';
            }
            echo '</ul>';
        }
    }

    /**
     * Checks if the current navigation item has child navigation items (submenus).
     *
     * @return bool True if there are submenus, false otherwise.
     */
    public function hasChildNav(array $visited = [])
    {
        $visited[(int) $this->id] = true;
        foreach ($this->getSubMenus() as $nav) {
            if (!isset($visited[(int) $nav->id])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Retrieves the submenu items associated with the current navigation item.
     *
     * @return array An array of submenu items (NavItem objects).
     */
    private function getSubMenus()
    {
        $menuType = $this->main ? 'main' : 'footer';
        return $this->siteContext->navChildren[$menuType][(int) $this->id] ?? [];
    }

    /**
     * Checks if the current navigation item is active (i.e., matches the current page or article).
     *
     * @return bool True if the navigation item is active, false otherwise.
     */
    public function isActive()
    {
        if ($this->item_type == 'page' && $this->siteContext->currentPage !== null) {
            return $this->siteContext->currentPage->id == $this->id_item;
        }

        if ($this->item_type == 'article' && $this->siteContext->currentArticle !== null) {
            return $this->siteContext->currentArticle->id == $this->id_item;
        }

        return false;
    }
}
