<?php

namespace DevCarl\Common\Services;

use DevCarl\Common\Utils\DbUtils;
use DevCarl\Common\Utils\StrUtils;
use PDO;

/**
 * Keep historical public paths tied to stable content identifiers.
 *
 * Destinations are deliberately not stored: the front office resolves the
 * current path from SiteContext so successive alias changes never create a
 * chain of redirects.
 */
class RedirectService
{
    private const TABLE = 'pm_url_history';
    private const SUPPORTED_MODULES = ['page', 'article'];

    private $pms_db;
    private $available = false;
    private $languageTagsCache;

    public function __construct($db)
    {
        $this->pms_db = $db;

        if ($db === false) {
            return;
        }

        try {
            $this->available = DbUtils::dbTableExists($db, self::TABLE);
        } catch (\Throwable $exception) {
            $this->available = false;
            error_log('Unable to inspect URL history availability: ' . $exception->getMessage());
        }
    }

    public function isAvailable()
    {
        return $this->available;
    }

    /**
     * Capture the paths and publication state before a content save.
     */
    public function capture($module, $itemId)
    {
        $module = strtolower(trim((string) $module));
        $itemId = (int) $itemId;

        if (!$this->available || !in_array($module, self::SUPPORTED_MODULES, true) || $itemId <= 0) {
            return [];
        }

        return $module === 'page'
            ? $this->capturePage($itemId)
            : $this->captureArticle($itemId);
    }

    /**
     * Compare a pre-save snapshot with the saved data and register old paths.
     *
     * @return array{changed: bool, created: int, maintenance_skipped: bool}
     */
    public function recordChanges($module, $itemId, array $before)
    {
        $result = [
            'changed' => false,
            'created' => 0,
            'maintenance_skipped' => false
        ];

        if (!$this->available || empty($before)) {
            return $result;
        }

        $after = $this->capture($module, $itemId);
        if (empty($after)) {
            return $result;
        }

        // A path intentionally reused by current content must not revive an
        // older redirect if that content is removed again later.
        $this->forgetSnapshotPaths($after);

        $changes = $this->collectChanges($before, $after);
        $result['changed'] = !empty($changes);

        if (empty($changes)) {
            return $result;
        }

        if (defined('PMS_MAINTENANCE_MODE') && (int) PMS_MAINTENANCE_MODE !== 0) {
            $result['maintenance_skipped'] = true;
            return $result;
        }

        foreach ($changes as $change) {
            if ($this->storePath($change)) {
                $result['created']++;
            }
        }

        return $result;
    }

    /**
     * Remove stale history entries shadowed by newly created content.
     */
    public function forgetCurrentPaths($module, $itemId)
    {
        if (!$this->available) {
            return;
        }

        $snapshot = $this->capture($module, $itemId);
        if (!empty($snapshot)) {
            $this->forgetSnapshotPaths($snapshot);
        }
    }

    /**
     * Resolve an historical source to the current public path.
     *
     * SiteContext contains only content currently available in the selected
     * language, so publication dates and language visibility remain enforced.
     */
    public function resolve($sourcePath, $lang, $siteContext)
    {
        if (!$this->available || !is_object($siteContext)) {
            return null;
        }

        $sourcePath = self::normalizePath($sourcePath);
        $lang = (int) $lang;
        if ($sourcePath === '' || $lang <= 0) {
            return null;
        }

        $statement = $this->pms_db->prepare(
            'SELECT `id`, `module`, `item_id` FROM ' . self::TABLE
            . ' WHERE `source_hash` = :source_hash AND `source_path` = :source_path'
            . ' AND `lang` = :lang LIMIT 1'
        );
        if (!$statement->execute([
            ':source_hash' => hash('sha256', $sourcePath),
            ':source_path' => $sourcePath,
            ':lang' => $lang
        ])) {
            return null;
        }

        $history = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($history)) {
            return null;
        }

        $module = (string) ($history['module'] ?? '');
        $itemId = (int) ($history['item_id'] ?? 0);
        $target = null;

        if ($module === 'page' && method_exists($siteContext, 'getPage')) {
            $content = $siteContext->getPage($itemId);
            $target = is_object($content) ? ($content->path ?? null) : null;
        } elseif ($module === 'article' && method_exists($siteContext, 'getArticle')) {
            $content = $siteContext->getArticle($itemId);
            // Custom URLs may be external and are deliberately outside the
            // automatic redirect feature.
            if (is_object($content) && trim((string) ($content->url ?? '')) === '') {
                $target = $content->path ?? null;
            }
        }

        if (!self::isLocalPath($target)) {
            return null;
        }

        $normalizedTarget = self::normalizePath($target, true);
        if ($normalizedTarget === $sourcePath) {
            return null;
        }

        try {
            $touch = $this->pms_db->prepare(
                'UPDATE ' . self::TABLE
                . ' SET `hit_count` = `hit_count` + 1, `last_hit_at` = :last_hit_at'
                . ' WHERE `id` = :id'
            );
            $touch->execute([
                ':last_hit_at' => time(),
                ':id' => (int) $history['id']
            ]);
        } catch (\Throwable $exception) {
            // Analytics are best-effort and must never prevent the redirect.
            error_log('Unable to update URL history counters: ' . $exception->getMessage());
        }

        return (string) $target;
    }

    /**
     * Canonical history form: no host, query string or outer slash.
     * DOCBASE is removed only for a path coming from SiteContext.
     */
    public static function normalizePath($path, $stripDocbase = false)
    {
        if (!is_string($path) || trim($path) === '') {
            return '';
        }

        $parts = parse_url(trim($path));
        if (!is_array($parts) || isset($parts['scheme']) || isset($parts['host'])) {
            return '';
        }

        $path = (string) ($parts['path'] ?? '');
        $path = preg_replace('/[\x00-\x1F\x7F]/', '', str_replace('\\', '/', $path));
        if (!is_string($path)) {
            return '';
        }

        $path = '/' . ltrim($path, '/');
        if ($stripDocbase && defined('DOCBASE') && DOCBASE !== '/') {
            $docPath = '/' . trim((string) DOCBASE, '/');
            if ($path === $docPath) {
                $path = '/';
            } elseif ($docPath !== '/' && strpos($path, $docPath . '/') === 0) {
                $path = substr($path, strlen($docPath));
            }
        }

        return trim($path, '/');
    }

    private static function isLocalPath($path)
    {
        if (!is_string($path) || trim($path) === '' || strpos(trim($path), '//') === 0) {
            return false;
        }

        $parts = parse_url(trim($path));
        return is_array($parts)
            && !isset($parts['scheme'])
            && !isset($parts['host'])
            && !isset($parts['user'])
            && !isset($parts['pass']);
    }

    private function capturePage($itemId)
    {
        $pageRows = $this->fetchRows('page', $itemId);
        if (empty($pageRows)) {
            return [];
        }

        $snapshot = [
            'module' => 'page',
            'item_id' => $itemId,
            'content' => $this->buildEntry('page', $itemId, $pageRows),
            'children' => []
        ];

        $statement = $this->pms_db->prepare(
            'SELECT `id`, `lang`, `alias`, `url`, `id_page`, `checked`, `robots`,'
            . ' `publish_date`, `unpublish_date`, `show_langs`, `hide_langs`'
            . ' FROM pm_article WHERE `id_page` = :page_id ORDER BY `id`, `lang`'
        );
        if (!$statement->execute([':page_id' => $itemId])) {
            return $snapshot;
        }

        $articles = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $articles[(int) $row['id']][] = $row;
        }
        foreach ($articles as $articleId => $articleRows) {
            $snapshot['children'][$articleId] = $this->buildEntry(
                'article',
                $articleId,
                $articleRows,
                $pageRows
            );
        }

        return $snapshot;
    }

    private function captureArticle($itemId)
    {
        $articleRows = $this->fetchRows('article', $itemId);
        if (empty($articleRows)) {
            return [];
        }

        $global = $this->globalRow($articleRows);
        $pageId = (int) ($global['id_page'] ?? 0);
        $pageRows = $pageId > 0 ? $this->fetchRows('page', $pageId) : [];

        return [
            'module' => 'article',
            'item_id' => $itemId,
            'content' => $this->buildEntry('article', $itemId, $articleRows, $pageRows),
            'children' => []
        ];
    }

    private function fetchRows($module, $itemId)
    {
        if ($module === 'page') {
            $sql = 'SELECT `id`, `lang`, `alias`, `checked`, `robots`, `show_langs`, `hide_langs`'
                . ' FROM pm_page WHERE `id` = :id ORDER BY `lang`';
        } else {
            $sql = 'SELECT `id`, `lang`, `alias`, `url`, `id_page`, `checked`, `robots`,'
                . ' `publish_date`, `unpublish_date`, `show_langs`, `hide_langs`'
                . ' FROM pm_article WHERE `id` = :id ORDER BY `lang`';
        }

        $statement = $this->pms_db->prepare($sql);
        if (!$statement->execute([':id' => (int) $itemId])) {
            return [];
        }

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function buildEntry($module, $itemId, array $rows, array $parentRows = [])
    {
        $paths = [];
        $tags = $this->languageTags();
        $parentByLang = $this->rowsByLanguage($parentRows);

        foreach ($this->rowsByLanguage($rows) as $lang => $row) {
            if (!$this->tracksLanguage($lang, $tags)) {
                continue;
            }

            if ($module === 'article') {
                if (trim((string) ($row['url'] ?? '')) !== '' || !isset($parentByLang[$lang])) {
                    continue;
                }
                $paths[$lang] = $this->articlePath(
                    (string) ($parentByLang[$lang]['alias'] ?? ''),
                    (string) ($row['alias'] ?? ''),
                    $lang,
                    $tags
                );
            } else {
                $paths[$lang] = $this->pagePath((string) ($row['alias'] ?? ''), $lang, $tags);
            }
        }

        return [
            'module' => $module,
            'item_id' => (int) $itemId,
            'state' => $this->stateFromRows($rows),
            'parent_state' => $module === 'article' ? $this->stateFromRows($parentRows) : [],
            'paths' => array_filter($paths, static function ($path) {
                return is_string($path);
            })
        ];
    }

    private function stateFromRows(array $rows)
    {
        $row = $this->globalRow($rows);
        if (empty($row)) {
            return [];
        }

        return [
            'checked' => (int) ($row['checked'] ?? 0),
            'robots' => (string) ($row['robots'] ?? ''),
            'publish_date' => $row['publish_date'] ?? null,
            'unpublish_date' => $row['unpublish_date'] ?? null,
            'show_langs' => (string) ($row['show_langs'] ?? ''),
            'hide_langs' => (string) ($row['hide_langs'] ?? '')
        ];
    }

    private function globalRow(array $rows)
    {
        foreach ($rows as $row) {
            if ((int) ($row['lang'] ?? 0) === (int) PMS_DEFAULT_LANG) {
                return $row;
            }
        }

        return reset($rows) ?: [];
    }

    private function rowsByLanguage(array $rows)
    {
        $result = [];
        foreach ($rows as $row) {
            $lang = (int) ($row['lang'] ?? 0);
            if ($lang > 0) {
                $result[$lang] = $row;
            }
        }
        return $result;
    }

    private function languageTags()
    {
        if (is_array($this->languageTagsCache)) {
            return $this->languageTagsCache;
        }

        $tags = [];
        $statement = $this->pms_db->query('SELECT `id`, `tag` FROM pm_lang WHERE `checked` = 1');
        if ($statement === false) {
            $this->languageTagsCache = $tags;
            return $this->languageTagsCache;
        }
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $tag = strtolower(trim((string) ($row['tag'] ?? '')));
            if ((int) ($row['id'] ?? 0) > 0 && preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})?$/i', $tag)) {
                $tags[(int) $row['id']] = $tag;
            }
        }
        $this->languageTagsCache = $tags;
        return $this->languageTagsCache;
    }

    private function tracksLanguage($lang, array $tags)
    {
        if ((int) PMS_LANG_ENABLED === 0) {
            return (int) $lang === (int) PMS_DEFAULT_LANG;
        }
        return isset($tags[(int) $lang]);
    }

    private function pagePath($alias, $lang, array $tags)
    {
        $alias = StrUtils::textFormat((string) $alias);
        $prefix = (int) PMS_LANG_ENABLED === 1 ? ($tags[(int) $lang] ?? '') : '';
        if ((int) PMS_LANG_ENABLED === 1 && $prefix === '') {
            return null;
        }
        return trim($prefix . ($prefix !== '' && $alias !== '' ? '/' : '') . $alias, '/');
    }

    private function articlePath($pageAlias, $articleAlias, $lang, array $tags)
    {
        $articleAlias = trim((string) $articleAlias);
        if ($articleAlias === '') {
            return null;
        }

        $pagePath = $this->pagePath($pageAlias, $lang, $tags);
        if (!is_string($pagePath)) {
            return null;
        }

        return trim($pagePath . '/' . rawurlencode($articleAlias), '/');
    }

    private function collectChanges(array $before, array $after)
    {
        $changes = [];
        $this->compareEntry($before['content'] ?? [], $after['content'] ?? [], $changes);

        if (($before['module'] ?? '') === 'page') {
            foreach ((array) ($before['children'] ?? []) as $articleId => $oldEntry) {
                if (isset($after['children'][$articleId])) {
                    $this->compareEntry($oldEntry, $after['children'][$articleId], $changes);
                }
            }
        }

        return $changes;
    }

    private function compareEntry(array $before, array $after, array &$changes)
    {
        $module = (string) ($before['module'] ?? '');
        $itemId = (int) ($before['item_id'] ?? 0);
        if (!in_array($module, self::SUPPORTED_MODULES, true) || $itemId <= 0) {
            return;
        }

        foreach ((array) ($before['paths'] ?? []) as $lang => $oldPath) {
            $lang = (int) $lang;
            $newPath = $after['paths'][$lang] ?? null;
            if (!is_string($oldPath) || !is_string($newPath) || $oldPath === '' || $oldPath === $newPath) {
                continue;
            }

            if (!$this->wasPublic($before, $lang)) {
                continue;
            }

            $changes[] = [
                'source_path' => $oldPath,
                'module' => $module,
                'item_id' => $itemId,
                'lang' => $lang
            ];
        }
    }

    private function wasPublic(array $entry, $lang)
    {
        $state = (array) ($entry['state'] ?? []);
        if (!$this->isRoutable($entry, $lang)
            || !$this->isIndexable((string) ($state['robots'] ?? ''))) {
            return false;
        }

        return true;
    }

    private function isRoutable(array $entry, $lang)
    {
        $state = (array) ($entry['state'] ?? []);
        if ((int) ($state['checked'] ?? 0) !== 1 || !$this->languageIsVisible($state, $lang)) {
            return false;
        }

        if (($entry['module'] ?? '') !== 'article') {
            return true;
        }

        $now = time();
        $publishDate = $state['publish_date'] ?? null;
        $unpublishDate = $state['unpublish_date'] ?? null;
        if ($publishDate !== null && (int) $publishDate > $now) {
            return false;
        }
        if ($unpublishDate !== null && (int) $unpublishDate <= $now) {
            return false;
        }

        $parentState = (array) ($entry['parent_state'] ?? []);
        return (int) ($parentState['checked'] ?? 0) === 1
            && $this->languageIsVisible($parentState, $lang);
    }

    private function isIndexable($robots)
    {
        $directives = preg_split('/[\s,]+/', strtolower(trim((string) $robots)), -1, PREG_SPLIT_NO_EMPTY);
        $directives = is_array($directives) ? $directives : [];
        return !in_array('noindex', $directives, true) && !in_array('none', $directives, true);
    }

    private function languageIsVisible(array $state, $lang)
    {
        $show = $this->csvIds((string) ($state['show_langs'] ?? ''));
        $hide = $this->csvIds((string) ($state['hide_langs'] ?? ''));
        return (empty($show) || in_array((int) $lang, $show, true))
            && !in_array((int) $lang, $hide, true);
    }

    private function csvIds($value)
    {
        if (trim((string) $value) === '') {
            return [];
        }
        return array_values(array_unique(array_filter(array_map('intval', explode(',', (string) $value)), static function ($id) {
            return $id > 0;
        })));
    }

    private function forgetSnapshotPaths(array $snapshot)
    {
        $entries = [(array) ($snapshot['content'] ?? [])];
        foreach ((array) ($snapshot['children'] ?? []) as $entry) {
            $entries[] = (array) $entry;
        }

        $statement = $this->pms_db->prepare(
            'DELETE FROM ' . self::TABLE
            . ' WHERE `source_hash` = :source_hash AND `source_path` = :source_path AND `lang` = :lang'
        );
        foreach ($entries as $entry) {
            foreach ((array) ($entry['paths'] ?? []) as $lang => $path) {
                if (!is_string($path) || $path === '' || !$this->isRoutable($entry, (int) $lang)) {
                    continue;
                }
                $statement->execute([
                    ':source_hash' => hash('sha256', $path),
                    ':source_path' => $path,
                    ':lang' => (int) $lang
                ]);
            }
        }
    }

    private function storePath(array $change)
    {
        $path = self::normalizePath($change['source_path'] ?? '');
        $module = (string) ($change['module'] ?? '');
        $itemId = (int) ($change['item_id'] ?? 0);
        $lang = (int) ($change['lang'] ?? 0);
        if ($path === '' || strlen($path) > 500 || !in_array($module, self::SUPPORTED_MODULES, true)
            || $itemId <= 0 || $lang <= 0
        ) {
            return false;
        }

        $statement = $this->pms_db->prepare(
            'INSERT INTO ' . self::TABLE
            . ' (`source_path`, `source_hash`, `module`, `item_id`, `lang`, `created_at`)'
            . ' VALUES (:source_path, :source_hash, :module, :item_id, :lang, :created_at)'
            . ' ON DUPLICATE KEY UPDATE `source_path` = VALUES(`source_path`),'
            . ' `module` = VALUES(`module`), `item_id` = VALUES(`item_id`),'
            . ' `lang` = VALUES(`lang`), `created_at` = VALUES(`created_at`),'
            . ' `hit_count` = 0, `last_hit_at` = NULL'
        );

        return $statement->execute([
            ':source_path' => $path,
            ':source_hash' => hash('sha256', $path),
            ':module' => $module,
            ':item_id' => $itemId,
            ':lang' => $lang,
            ':created_at' => time()
        ]);
    }
}
