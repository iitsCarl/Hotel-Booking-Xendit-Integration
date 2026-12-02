<?php

namespace DevCarl\Services;

use DOMDocument;
use DevCarl\Common\Utils\StrUtils;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Common\Utils\DbUtils;
use DevCarl\Common\Core\Extensions\Hooks;
use PDO;

class SitemapService
{
    public const MAX_URLS = 50000;

    private $pms_db;

    public function __construct($db)
    {
        $this->pms_db = $db;
    }

    /**
     * Build the current public sitemap without loading the mono-language
     * SiteContext or any media/widget data.
     */
    public function build()
    {
        if ($this->pms_db === false) {
            throw new \RuntimeException('The sitemap database is unavailable.');
        }

        $now = time();
        $languages = $this->fetchLanguages();
        $pages = $this->servedPages($this->fetchPages());
        $articles = $this->fetchArticles($now);
        $entries = $this->buildEntries(
            $languages,
            $pages,
            $articles,
            (int) PMS_LANG_ENABLED === 1,
            UrlUtils::getUrl(true),
            DOCBASE,
            $now,
            $this->systemRoutePaths()
        );
        $entries = $this->extensionEntries($entries, UrlUtils::getUrl(true));

        if (count($entries) > self::MAX_URLS) {
            error_log('Sitemap URL limit reached; only the first 50000 canonical URLs are exposed.');
            $entries = array_slice($entries, 0, self::MAX_URLS);
        }

        return [
            'xml' => $this->renderXml($entries),
            'last_modified' => $this->latestModification($entries),
            'count' => count($entries)
        ];
    }

    /**
     * Let extensions add their URLs through the sitemap.entries filter. Only
     * absolute URLs of the site are kept, with their modification timestamp (0 if unknown).
     *
     * @param array<string,array{loc:string,modified:int}> $entries Entries keyed by URL.
     * @param string $origin Site origin, e.g. https://www.example.com
     * @return array<string,array{loc:string,modified:int}>
     */
    public function extensionEntries(array $entries, $origin)
    {
        $filtered = Hooks::filter('sitemap.entries', $entries, $origin);
        if (!is_array($filtered) || $filtered === $entries) {
            return $entries;
        }

        $prefix = rtrim((string) $origin, '/') . '/';
        $accepted = [];
        foreach ($filtered as $entry) {
            $location = is_array($entry) && is_string($entry['loc'] ?? null) ? $entry['loc'] : '';
            if (
                $location === ''
                || strpos($location . '/', $prefix) !== 0
                || preg_match('/[\s<>"]/', $location)
                || strlen($location) > 2048
            ) {
                continue;
            }
            $modified = $entry['modified'] ?? null;
            $accepted[$location] = [
                'loc' => $location,
                'modified' => is_int($modified) ? max(0, $modified) : 0
            ];
        }

        return $accepted;
    }

    /**
     * The pages whose model the site serves: those of an extension that was
     * disabled answer 404, and stay out of the sitemap.
     *
     * @param array<int,array<string,mixed>> $pages Rows of pm_page, with their page_model.
     * @param callable|null $serves Whether a model is served, UrlUtils::servesPageModel() by default.
     * @return array<int,array<string,mixed>>
     */
    public function servedPages(array $pages, $serves = null)
    {
        $serves = is_callable($serves) ? $serves : [UrlUtils::class, 'servesPageModel'];
        $served = [];

        return array_values(array_filter($pages, static function ($page) use ($serves, &$served) {
            $model = (string) ($page['page_model'] ?? '');
            if (!array_key_exists($model, $served)) {
                $served[$model] = (bool) $serves($model);
            }

            return $served[$model];
        }));
    }

    /**
     * Pure transformation kept public so URL eligibility remains testable
     * without a database connection.
     */
    public function buildEntries(
        array $languages,
        array $pages,
        array $articles,
        $multilingual,
        $origin,
        $docbase,
        $now,
        array $reservedPaths = []
    ) {
        $selectedLanguages = $this->selectLanguages($languages, (bool) $multilingual);
        $origin = $this->normalizeOrigin($origin);
        $docbase = $this->normalizeDocbase($docbase);
        $now = (int) $now;
        $reservedPaths = array_fill_keys(array_filter(array_map(static function ($path) {
            return strtolower(trim((string) $path, '/'));
        }, $reservedPaths), static function ($path) {
            return $path !== '';
        }), true);
        if ($origin === '') {
            throw new \RuntimeException('A valid canonical origin is required for the sitemap.');
        }

        $entries = [];
        foreach ($pages as $page) {
            $lang = (int) ($page['lang'] ?? 0);
            if (!isset($selectedLanguages[$lang])
                || (int) ($page['checked'] ?? 0) !== 1
                || !$this->languageIsVisible($page, $lang)
                || !$this->isIndexable($page['robots'] ?? '')
            ) {
                continue;
            }

            $isHome = (int) ($page['home'] ?? 0) === 1;
            $alias = StrUtils::textFormat((string) ($page['alias'] ?? ''));
            if (!$isHome && $alias === '') {
                continue;
            }

            $segments = [];
            if ($multilingual) {
                $segments[] = $selectedLanguages[$lang];
            }
            if (!$isHome) {
                $segments[] = $alias;
            }

            if (isset($reservedPaths[strtolower(implode('/', $segments))])) {
                continue;
            }

            // The language root is canonical without a trailing slash because
            // the front rewrite rules redirect "/fr/" to "/fr". The
            // monolingual site root remains "/" (or "/docbase/").
            $location = $this->absolutePath($origin, $docbase, $segments, $isHome && !$multilingual);
            $this->addEntry($entries, $location, $this->modificationTime($page));
        }

        foreach ($articles as $article) {
            $lang = (int) ($article['lang'] ?? 0);
            $publishDate = $article['publish_date'] ?? null;
            $unpublishDate = $article['unpublish_date'] ?? null;
            if (!isset($selectedLanguages[$lang])
                || (int) ($article['checked'] ?? 0) !== 1
                || (int) ($article['page_checked'] ?? 0) !== 1
                || (int) ($article['page_home'] ?? 0) === 1
                || trim((string) ($article['url'] ?? '')) !== ''
                || !$this->languageIsVisible($article, $lang)
                || !$this->languageIsVisible($article, $lang, 'page_')
                || !$this->isIndexable($article['robots'] ?? '')
                || ($publishDate !== null && (int) $publishDate > $now)
                || ($unpublishDate !== null && (int) $unpublishDate <= $now)
            ) {
                continue;
            }

            $pageAlias = StrUtils::textFormat((string) ($article['page_alias'] ?? ''));
            $articleAlias = StrUtils::textFormat((string) ($article['alias'] ?? ''));
            if ($pageAlias === '' || $articleAlias === '') {
                continue;
            }

            $segments = [];
            if ($multilingual) {
                $segments[] = $selectedLanguages[$lang];
            }
            $segments[] = $pageAlias;
            $segments[] = rawurlencode($articleAlias);

            if (isset($reservedPaths[strtolower(implode('/', $segments))])) {
                continue;
            }

            $location = $this->absolutePath($origin, $docbase, $segments, false);
            $modified = max(
                $this->modificationTime($article),
                (int) ($article['page_edit_date'] ?? 0),
                (int) ($article['page_add_date'] ?? 0)
            );
            $this->addEntry($entries, $location, $modified);
        }

        ksort($entries, SORT_STRING);
        return array_values($entries);
    }

    public function renderXml(array $entries)
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = true;
        $urlset = $document->createElementNS('http://www.sitemaps.org/schemas/sitemap/0.9', 'urlset');
        $document->appendChild($urlset);

        foreach ($entries as $entry) {
            $location = (string) ($entry['loc'] ?? '');
            if ($location === '') {
                continue;
            }

            $url = $document->createElement('url');
            $loc = $document->createElement('loc');
            $loc->appendChild($document->createTextNode($location));
            $url->appendChild($loc);

            $modified = (int) ($entry['modified'] ?? 0);
            if ($modified > 0) {
                $lastmod = $document->createElement('lastmod');
                $lastmod->appendChild($document->createTextNode(gmdate('c', $modified)));
                $url->appendChild($lastmod);
            }
            $urlset->appendChild($url);
        }

        $xml = $document->saveXML();
        if (!is_string($xml)) {
            throw new \RuntimeException('Unable to render the sitemap XML.');
        }
        return $xml;
    }

    private function fetchLanguages()
    {
        $statement = $this->pms_db->query(
            'SELECT `id`, `tag`, `main`, `checked` FROM pm_lang ORDER BY `rank`, `id`'
        );
        if ($statement === false) {
            throw new \RuntimeException('Unable to load sitemap languages.');
        }
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function fetchPages()
    {
        $trashExclusion = DbUtils::dbTrashExclusion($this->pms_db, 'page', 'pm_page');
        $statement = $this->pms_db->query(
            'SELECT `id`, `lang`, `alias`, `home`, `checked`, `robots`, `add_date`, `edit_date`,'
            . ' `show_langs`, `hide_langs`, `page_model` FROM pm_page'
            . ($trashExclusion !== '' ? ' WHERE ' . $trashExclusion : '')
            . ' ORDER BY `id`, `lang`'
        );
        if ($statement === false) {
            throw new \RuntimeException('Unable to load sitemap pages.');
        }
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function fetchArticles($now)
    {
        $articleTrashExclusion = DbUtils::dbTrashExclusion($this->pms_db, 'article', 'a');
        $pageTrashExclusion = DbUtils::dbTrashExclusion($this->pms_db, 'page', 'p');
        $statement = $this->pms_db->prepare(
            'SELECT a.`id`, a.`lang`, a.`alias`, a.`url`, a.`checked`, a.`robots`,'
            . ' a.`add_date`, a.`edit_date`, a.`publish_date`, a.`unpublish_date`,'
            . ' a.`show_langs`, a.`hide_langs`, p.`alias` AS `page_alias`,'
            . ' p.`home` AS `page_home`, p.`checked` AS `page_checked`,'
            . ' p.`add_date` AS `page_add_date`, p.`edit_date` AS `page_edit_date`,'
            . ' p.`show_langs` AS `page_show_langs`, p.`hide_langs` AS `page_hide_langs`'
            . ' FROM pm_article a INNER JOIN pm_page p ON p.`id` = a.`id_page` AND p.`lang` = a.`lang`'
            . ' WHERE (a.`publish_date` IS NULL OR a.`publish_date` <= :publish_now)'
            . ' AND (a.`unpublish_date` IS NULL OR a.`unpublish_date` > :unpublish_now)'
            . ($articleTrashExclusion !== '' ? ' AND ' . $articleTrashExclusion : '')
            . ($pageTrashExclusion !== '' ? ' AND ' . $pageTrashExclusion : '')
            . ' ORDER BY a.`id`, a.`lang`'
        );
        if (!$statement->execute([
            ':publish_now' => (int) $now,
            ':unpublish_now' => (int) $now
        ])) {
            throw new \RuntimeException('Unable to load sitemap articles.');
        }
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function systemRoutePaths()
    {
        $routeJson = file_get_contents(dirname(__DIR__) . '/config/routes.json');
        $routes = is_string($routeJson) ? json_decode($routeJson, true) : null;
        if (!is_array($routes) || !isset($routes['system']) || !is_array($routes['system'])) {
            throw new \RuntimeException('Unable to load reserved system routes for the sitemap.');
        }
        return array_keys($routes['system']);
    }

    private function selectLanguages(array $languages, $multilingual)
    {
        $active = [];
        $mainId = 0;
        foreach ($languages as $language) {
            $id = (int) ($language['id'] ?? 0);
            $tag = strtolower(trim((string) ($language['tag'] ?? '')));
            if ($id <= 0 || (int) ($language['checked'] ?? 0) !== 1
                || !preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})?$/i', $tag)
            ) {
                continue;
            }
            $active[$id] = $tag;
            if ((int) ($language['main'] ?? 0) === 1) {
                $mainId = $id;
            }
        }

        if ($multilingual) {
            return $active;
        }
        if ($mainId > 0 && isset($active[$mainId])) {
            return [$mainId => $active[$mainId]];
        }
        if (empty($active)) {
            return [];
        }
        $firstId = (int) array_key_first($active);
        return [$firstId => $active[$firstId]];
    }

    private function addEntry(array &$entries, $location, $modified)
    {
        $location = trim((string) $location);
        if ($location === '' || strlen($location) > 2048) {
            return;
        }
        $modified = max(0, (int) $modified);
        if (!isset($entries[$location]) || $modified > (int) $entries[$location]['modified']) {
            $entries[$location] = ['loc' => $location, 'modified' => $modified];
        }
    }

    private function modificationTime(array $row)
    {
        return max(0, (int) ($row['edit_date'] ?? 0), (int) ($row['add_date'] ?? 0));
    }

    private function latestModification(array $entries)
    {
        $latest = 0;
        foreach ($entries as $entry) {
            $latest = max($latest, (int) ($entry['modified'] ?? 0));
        }
        return $latest;
    }

    private function isIndexable($robots)
    {
        $directives = preg_split('/[\s,]+/', strtolower(trim((string) $robots)), -1, PREG_SPLIT_NO_EMPTY);
        $directives = is_array($directives) ? $directives : [];
        return !in_array('noindex', $directives, true) && !in_array('none', $directives, true);
    }

    private function languageIsVisible(array $row, $lang, $prefix = '')
    {
        $show = $this->csvIds((string) ($row[$prefix . 'show_langs'] ?? ''));
        $hide = $this->csvIds((string) ($row[$prefix . 'hide_langs'] ?? ''));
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

    private function normalizeOrigin($origin)
    {
        $parts = parse_url(trim((string) $origin));
        if (!is_array($parts)
            || !in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
            || empty($parts['host'])
        ) {
            return '';
        }
        $origin = strtolower((string) $parts['scheme']) . '://' . strtolower((string) $parts['host']);
        if (isset($parts['port'])) {
            $origin .= ':' . (int) $parts['port'];
        }
        return rtrim($origin, '/');
    }

    private function normalizeDocbase($docbase)
    {
        $docbase = preg_replace('/[\x00-\x1F\x7F]/', '', str_replace('\\', '/', (string) $docbase));
        $docbase = '/' . trim((string) $docbase, '/');
        return $docbase === '/' ? '/' : $docbase . '/';
    }

    private function absolutePath($origin, $docbase, array $segments, $trailingSlash)
    {
        $path = $docbase . implode('/', array_map(static function ($segment) {
            return trim((string) $segment, '/');
        }, $segments));
        if ($trailingSlash) {
            $path = rtrim($path, '/') . '/';
        } else {
            $path = rtrim($path, '/');
        }
        if ($path === '') {
            $path = '/';
        }
        return $origin . $path;
    }
}
