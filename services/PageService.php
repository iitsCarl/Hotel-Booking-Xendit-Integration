<?php

namespace DevCarl\Services;

use DevCarl\Models\Page;
use DevCarl\Common\Utils\StrUtils;
use DevCarl\Common\Utils\DbUtils;
use PDO;

class PageService
{
    protected $pms_db;
    protected $siteContext;
    private $pagesByAlias = [];

    public function __construct($db, $siteContext)
    {
        $this->pms_db = $db;
        $this->siteContext = $siteContext;
    }

    /**
     * Load the public page catalogue with media and comment counts in three
     * bounded queries, regardless of the number of pages.
     */
    public function getAllPages()
    {
        $trashExclusion = DbUtils::dbTrashExclusion($this->pms_db, 'page', 'pm_page');
        $stmt = $this->pms_db->prepare(
            'SELECT * FROM pm_page
             WHERE checked = 1
               AND lang = :lang
               AND (show_langs IS NULL OR show_langs = \'\' OR show_langs REGEXP :show_lang)
               AND (hide_langs IS NULL OR hide_langs = \'\' OR hide_langs NOT REGEXP :hide_lang)'
             . ($trashExclusion !== '' ? ' AND ' . $trashExclusion : '') . '
             ORDER BY `rank`, `id`'
        );
        $langPattern = '(^|,)' . (int) PMS_LANG_ID . '(,|$)';
        if (!$stmt->execute([
            ':lang' => (int) PMS_LANG_ID,
            ':show_lang' => $langPattern,
            ':hide_lang' => $langPattern
        ])) {
            return ['pages' => [], 'children' => []];
        }

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $pages = [];
        $children = [];
        $this->pagesByAlias = [];

        foreach ($rows as $row) {
            // Rich text stays raw in the catalogue; Controller::render()
            // sanitizes only the page or article actually displayed.
            $page = new Page($this->pms_db, $this->siteContext);
            $page->populateProperties($row);
            $page->path = $this->buildPath((string) $page->alias);
            $page->images = [];
            $page->files = [];
            $page->num_comments = 0;
            $page->itemComments = [];

            $id = (int) $page->id;
            $pages[$id] = $page;
            $this->pagesByAlias[(string) $page->alias] = $page;
        }

        if ($pages) {
            $this->attachFiles($pages);
            $this->attachCommentCounts($pages);
        }

        foreach ($pages as $page) {
            $parentId = max(0, (int) ($page->id_parent ?? 0));
            $children[$parentId][] = $page;
        }

        return ['pages' => $pages, 'children' => $children];
    }

    public function getPage($identifier)
    {
        if (is_numeric($identifier)) {
            return $this->siteContext->allPages[(int) $identifier] ?? null;
        }

        return is_string($identifier) ? ($this->pagesByAlias[$identifier] ?? null) : null;
    }

    /**
     * The page of an address: its alias only, even when the alias is a number
     * ("404", "2026"), which getPage() would take for an id.
     */
    public function getPageByAlias(string $alias)
    {
        return $this->pagesByAlias[$alias] ?? null;
    }

    public function getHomePage()
    {
        foreach ($this->siteContext->allPages as $page) {
            if ((int) $page->home === 1) {
                return $page;
            }
        }

        return null;
    }

    /**
     * Published translations of a page, keyed by language id. Translations
     * share the page id; each row must be visible in its own language.
     *
     * @return array<int, array{alias: string, home: bool}>
     */
    public function getTranslations($pageId)
    {
        $pageId = (int) $pageId;
        if ($pageId <= 0) {
            return [];
        }

        $trashExclusion = DbUtils::dbTrashExclusion($this->pms_db, 'page', 'pm_page');
        $stmt = $this->pms_db->prepare(
            'SELECT lang, alias, home FROM pm_page
             WHERE id = :id AND checked = 1
               AND (show_langs IS NULL OR show_langs = \'\' OR CONCAT(\',\', show_langs, \',\') LIKE CONCAT(\'%,\', lang, \',%\'))
               AND (hide_langs IS NULL OR hide_langs = \'\' OR CONCAT(\',\', hide_langs, \',\') NOT LIKE CONCAT(\'%,\', lang, \',%\'))'
             . ($trashExclusion !== '' ? ' AND ' . $trashExclusion : '')
        );
        if (!$stmt || !$stmt->execute([':id' => $pageId])) {
            return [];
        }

        $translations = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $translations[(int) $row['lang']] = [
                'alias' => StrUtils::textFormat((string) $row['alias']),
                'home' => (int) $row['home'] === 1
            ];
        }

        return $translations;
    }

    public function getTopPageId($pageId = null)
    {
        $currentId = $pageId === null
            ? (int) ($this->siteContext->currentPage->id ?? 0)
            : (int) $pageId;
        $topId = $currentId;
        $visited = [];

        while (
            $currentId > 0
            && isset($this->siteContext->allPages[$currentId])
            && !isset($visited[$currentId])
        ) {
            $visited[$currentId] = true;
            $parentId = (int) ($this->siteContext->allPages[$currentId]->id_parent ?? 0);
            if ($parentId <= 0 || !isset($this->siteContext->allPages[$parentId])) {
                break;
            }
            $topId = $parentId;
            $currentId = $parentId;
        }

        return $topId;
    }

    private function attachFiles(array $pages)
    {
        [$in, $params] = $this->buildIdList(array_keys($pages), 'page');
        $params[':lang'] = (int) PMS_LANG_ID;
        $stmt = $this->pms_db->prepare(
            "SELECT id, id_item, file, label, type, `rank`
             FROM pm_page_file
             WHERE id_item IN ($in)
               AND lang = :lang
               AND checked = 1
               AND file != ''
               AND type IN ('image', 'other')
             ORDER BY id_item, `rank`, id"
        );
        if (!$stmt->execute($params)) {
            return;
        }

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $file) {
            $pageId = (int) $file['id_item'];
            if (!isset($pages[$pageId])) {
                continue;
            }
            $file['id'] = (int) $file['id'];
            $file['file'] = basename((string) $file['file']);
            if ($file['id'] <= 0 || $file['file'] === '') {
                continue;
            }
            if ($file['type'] === 'image') {
                $pages[$pageId]->images[] = $file;
            } else {
                $pages[$pageId]->files[] = $file;
            }
        }
    }

    private function attachCommentCounts(array $pages)
    {
        [$in, $params] = $this->buildIdList(array_keys($pages), 'comment_page');
        $stmt = $this->pms_db->prepare(
            "SELECT id_item, COUNT(*) AS comment_count
             FROM pm_comment
             WHERE item_type = 'page' AND checked = 1 AND id_item IN ($in)
             GROUP BY id_item"
        );
        if (!$stmt->execute($params)) {
            return;
        }

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $pageId = (int) $row['id_item'];
            if (isset($pages[$pageId])) {
                $pages[$pageId]->num_comments = (int) $row['comment_count'];
            }
        }
    }

    private function buildIdList(array $ids, $prefix)
    {
        $placeholders = [];
        $params = [];
        foreach (array_values(array_unique(array_map('intval', $ids))) as $index => $id) {
            $placeholder = ':' . $prefix . '_' . $index;
            $placeholders[] = $placeholder;
            $params[$placeholder] = $id;
        }

        return [implode(', ', $placeholders), $params];
    }

    private function buildPath($alias)
    {
        $langTag = PMS_LANG_ENABLED ? PMS_LANG_TAG . '/' : '';
        return rtrim(DOCBASE, '/') . '/' . $langTag . StrUtils::textFormat($alias);
    }
}
