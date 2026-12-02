<?php

namespace DevCarl\Extensions\Multiresorts;

use PDO;
use DevCarl\Common\Utils\DbUtils;
use DevCarl\Extensions\Multiresorts\Repositories\ActivityRepository;
use DevCarl\Extensions\Multiresorts\Repositories\CatalogRepository;

/**
 * Adds the hotel, destination and activity pages of every published
 * language to the sitemap (sitemap.entries filter).
 */
final class SitemapEntries
{
    /** @var PDO */
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function add(array $entries, $origin): array
    {
        $languages = $this->languages();
        if ($languages === []) {
            return $entries;
        }

        $repository = new CatalogRepository($this->db, 0);
        $root = rtrim((string) $origin, '/') . '/' . ltrim((string) DOCBASE, '/');
        $published = [
            // Panda Resort shows its property on its Rooms page, already in the sitemap.
            CatalogRepository::HOTEL_MODEL => Edition::isResort() ? [] : $repository->publishedAliases('hotel'),
            CatalogRepository::DESTINATION_MODEL => $repository->publishedAliases('destination'),
            ActivityRepository::ACTIVITY_MODEL => (new ActivityRepository($this->db, 0))->publishedAliases()
        ];
        foreach ($published as $model => $aliases) {
            $pageAliases = $this->pageAliases($model);
            foreach ($aliases as $lang => $items) {
                if (!isset($languages[$lang], $pageAliases[$lang])) {
                    continue;
                }
                $prefix = $root . ((int) PMS_LANG_ENABLED === 1 ? rawurlencode($languages[$lang]) . '/' : '')
                    . rawurlencode($pageAliases[$lang]) . '/';
                foreach ($items as $item) {
                    $location = $prefix . rawurlencode($item['alias']);
                    $entries[$location] = ['loc' => $location, 'modified' => $item['modified']];
                }
            }
        }

        return $entries;
    }

    /**
     * @return array<int,string> Published language id => tag.
     */
    private function languages(): array
    {
        // The sitemap is a system route: the locale constants are not defined yet.
        $statement = $this->db->query('SELECT id, tag, main FROM pm_lang WHERE checked = 1 ORDER BY main DESC, `rank`, id');
        $languages = [];
        foreach ($statement ? $statement->fetchAll(PDO::FETCH_ASSOC) : [] as $row) {
            if (preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/i', (string) $row['tag'])) {
                $languages[(int) $row['id']] = (string) $row['tag'];
            }
        }
        if ((int) PMS_LANG_ENABLED !== 1) {
            $languages = array_slice($languages, 0, 1, true);
        }

        return $languages;
    }

    /**
     * @return array<int,string> Language id => alias of the indexable page showing the model.
     */
    private function pageAliases(string $articleModel): array
    {
        $trash = DbUtils::dbTrashExclusion($this->db, 'page', 'p');
        $statement = $this->db->prepare(
            'SELECT p.lang, p.alias FROM pm_page p WHERE p.article_model = :model AND p.checked = 1'
            . " AND p.alias != '' AND (p.robots IS NULL OR p.robots NOT LIKE 'noindex%')"
            . ($trash !== '' ? ' AND ' . $trash : '') . ' ORDER BY p.`rank`, p.id'
        );
        $aliases = [];
        if ($statement && $statement->execute([':model' => $articleModel])) {
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $aliases[(int) $row['lang']] = $aliases[(int) $row['lang']] ?? (string) $row['alias'];
            }
        }

        return $aliases;
    }
}
