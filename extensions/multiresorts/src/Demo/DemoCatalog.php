<?php

namespace DevCarl\Extensions\Multiresorts\Demo;

use PDO;

/**
 * The catalogue of the demo installed on a new site, so that a site with
 * the extension opens on hotels, not on an empty search: destinations,
 * hotels, rooms, rates, offers, rules, services, activities, taxes and a
 * promo code, from demo/catalog.json (tools/demo-export.php), with their
 * photos under CC0. Everything stays editable, and the site unpublishes or
 * deletes what it does not want.
 *
 * Only a new site without any hotel nor destination receives it with the
 * extension (NewSite); a site that has its own content may install it from
 * its dashboard to try, while its catalogue is empty. A live site keeps its
 * own catalogue. Rows keep their ids, so that they still point
 * at each other; the facilities and themes they use are matched with those
 * of the site by their name, or added. Dates are relative to the
 * year of installation, and the hotels have neither e-mail address nor
 * website, so that no booking made to try the site is ever sent to the
 * demo, and no visitor to a real business.
 */
final class DemoCatalog
{
    /**
     * Tables of the catalogue, in the order they are installed: whether a
     * row has one line per language, its dates, and the columns emptied.
     */
    public const TABLES = [
        'pm_destination' => ['multilingual' => true],
        'pm_hotel' => ['multilingual' => true, 'clear' => ['users', 'email', 'web']],
        'pm_room' => ['multilingual' => true, 'clear' => ['users']],
        'pm_rate' => ['dates' => ['start_date', 'end_date']],
        'pm_rate_plan' => ['multilingual' => true, 'dates' => ['stay_from', 'stay_until', 'book_from', 'book_until']],
        'pm_restriction' => ['dates' => ['start_date', 'end_date']],
        'pm_service' => ['multilingual' => true, 'dates' => ['start_date', 'end_date']],
        'pm_tax' => ['multilingual' => true],
        'pm_coupon' => ['dates' => ['valid_from', 'valid_until', 'stay_from', 'stay_until']],
        'pm_hotel_activity' => ['multilingual' => true],
        'pm_hotel_activity_session' => ['dates' => ['start_date', 'end_date']]
    ];
    /** Tables whose photos are installed, with the prefix of their keys in demo/photos. */
    private const PHOTOS = ['pm_destination' => 'destination', 'pm_hotel' => 'hotel', 'pm_room' => 'room', 'pm_hotel_activity' => 'activity'];

    /** @var PDO */
    private $db;
    /** @var DemoMedia */
    private $media;
    /** @var array See tools/demo-export.php. */
    private $catalog;
    /** @var array<int,string> Language id => code ("fr", "en"). */
    private $languages = [];

    public function __construct(PDO $db, DemoMedia $media, array $catalog)
    {
        $this->db = $db;
        $this->media = $media;
        $this->catalog = $catalog;
        foreach ($db->query('SELECT id, tag FROM pm_lang ORDER BY main DESC, `rank`, id')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $this->languages[(int) $row['id']] = strtolower(substr((string) $row['tag'], 0, 2));
        }
    }

    /**
     * The catalogue installed with the extension, on a new site only: a site
     * that has its own content starts with an empty catalogue, and installs
     * this one from its dashboard if it wants to try (installNow()).
     *
     * @return array<string,int> Rows installed by table; empty when the site has a catalogue or its own content.
     */
    public function install(): array
    {
        return NewSite::check($this->db) ? $this->installNow() : [];
    }

    /**
     * The catalogue on a site without any hotel nor destination, new or not.
     *
     * @return array<string,int> Rows installed by table; empty when the site has a catalogue.
     */
    public function installNow(): array
    {
        if ($this->languages === [] || !isset($this->catalog['tables'])
            || (int) $this->db->query('SELECT COUNT(*) FROM pm_hotel')->fetchColumn() > 0
            || (int) $this->db->query('SELECT COUNT(*) FROM pm_destination')->fetchColumn() > 0) {
            return [];
        }

        $year = (int) gmdate('Y');
        $facilities = $this->facilities();
        $themes = $this->themes();
        $report = [];
        foreach (self::TABLES as $table => $rules) {
            $rows = $this->catalog['tables'][$table] ?? [];
            // The taxes of a site that has some are its own.
            if ($rows === [] || ($table === 'pm_tax' && (int) $this->db->query('SELECT COUNT(*) FROM pm_tax')->fetchColumn() > 0)) {
                continue;
            }
            $columns = $this->columns($table);
            $count = 0;
            foreach (!empty($rules['multilingual']) ? self::byLanguage($rows, $this->languages) : array_map(static function (array $row) {
                return [0 => $row];
            }, $rows) as $versions) {
                foreach ($versions as $lang => $row) {
                    foreach ($rules['dates'] ?? [] as $column) {
                        $row[$column] = is_string($row[$column] ?? null) ? self::absoluteDate($row[$column], $year) : null;
                    }
                    foreach ($rules['clear'] ?? [] as $column) {
                        $row[$column] = '';
                    }
                    if (isset($row['facilities'])) {
                        $row['facilities'] = self::remap((string) $row['facilities'], $facilities);
                    }
                    if ($table === 'pm_hotel' && isset($row['tags'])) {
                        $row['tags'] = self::remap((string) $row['tags'], $themes);
                    }
                    if ($lang > 0) {
                        $row['lang'] = $lang;
                    }
                    foreach (['add_date', 'edit_date'] as $column) {
                        $row[$column] = time();
                    }
                    $count += $this->insert($table, array_intersect_key($row, $columns)) ? 1 : 0;
                }
            }
            $report[$table] = $count;
        }

        $this->photos();
        $this->featuredDestinations();
        $this->activitiesMenu();

        return $report;
    }

    /**
     * The Activities page in the main menu, after the Destinations: a new
     * site had no activity when the page was created, so it was left out.
     */
    private function activitiesMenu(): void
    {
        $pages = $this->rows("SELECT id, lang, name FROM pm_page WHERE page_model = 'multiresorts_activities' AND checked = 1 ORDER BY id");
        if ($pages === [] || ($this->catalog['tables']['pm_hotel_activity'] ?? []) === []
            || (int) $this->scalar("SELECT COUNT(*) FROM pm_menu WHERE item_type = 'page' AND id_item = :page", [':page' => (int) $pages[0]['id']]) > 0) {
            return;
        }
        $destinations = $this->scalar(
            "SELECT m.`rank` FROM pm_menu m INNER JOIN pm_page p ON p.id = m.id_item AND p.lang = m.lang"
            . " WHERE m.item_type = 'page' AND m.main = 1 AND p.page_model = 'multiresorts_destinations' ORDER BY m.id LIMIT 1"
        );
        $rank = $destinations !== false ? (int) $destinations : (int) $this->scalar('SELECT COALESCE(MAX(`rank`), 0) + 1 FROM pm_menu');
        $id = (int) $this->scalar('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_menu');
        foreach ($pages as $page) {
            if ((int) $page['id'] !== (int) $pages[0]['id']) {
                continue;
            }
            $this->insert('pm_menu', [
                'id' => $id, 'lang' => (int) $page['lang'], 'name' => (string) $page['name'], 'title' => '', 'id_parent' => null,
                'item_type' => 'page', 'id_item' => (int) $page['id'], 'url' => '', 'main' => 1, 'footer' => 0, 'checked' => 1, 'rank' => $rank
            ]);
        }
    }

    /**
     * A date of the catalogue relative to a year: "@1-07-01" for the first
     * of July of the next year.
     */
    public static function relativeDate(int $timestamp, int $year): string
    {
        return '@' . ((int) gmdate('Y', $timestamp) - $year) . gmdate('-m-d', $timestamp);
    }

    /**
     * The date of the catalogue for a year, at midnight UTC; the 29th of
     * February of a year that has none is the 28th.
     */
    public static function absoluteDate(string $relative, int $year): ?int
    {
        if (!preg_match('/^@(-?\d{1,2})-(\d{2})-(\d{2})$/', $relative, $parts)) {
            return null;
        }
        $target = $year + (int) $parts[1];
        $month = (int) $parts[2];
        $day = (int) $parts[3];
        if ($month === 2 && $day === 29 && !checkdate(2, 29, $target)) {
            $day = 28;
        }

        return checkdate($month, $day, $target) ? gmmktime(0, 0, 0, $month, $day, $target) : null;
    }

    /**
     * The version of each row for every language of the site: that of its
     * language, else the English one, else the first.
     *
     * @param array<int,array<string,mixed>> $rows Rows of the catalogue, "lang" being a code.
     * @param array<int,string> $languages Language id of the site => code.
     * @return array<int,array<int,array<string,mixed>>> Row id => language id => row.
     */
    public static function byLanguage(array $rows, array $languages): array
    {
        $versions = [];
        foreach ($rows as $row) {
            $versions[(int) $row['id']][(string) $row['lang']] = $row;
        }
        $result = [];
        foreach ($versions as $id => $byCode) {
            foreach ($languages as $lang => $code) {
                $result[$id][$lang] = $byCode[$code] ?? $byCode['en'] ?? reset($byCode);
            }
        }

        return $result;
    }

    /**
     * Ids of a list ("1,5,9") through a map; ids without match are dropped.
     *
     * @param array<int,int> $map
     */
    public static function remap(string $ids, array $map): string
    {
        $result = [];
        foreach (preg_split('/\s*,\s*/', trim($ids), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $id) {
            if (isset($map[(int) $id])) {
                $result[] = $map[(int) $id];
            }
        }

        return implode(',', array_unique($result));
    }

    /**
     * Facilities of the catalogue matched with those of the site by their
     * name, in any language. An icon does not tell a facility: several share
     * one, and the "pets allowed" of a site is not the "pets not allowed" of
     * the catalogue, which both draw a paw. A facility of the site is given
     * to one facility of the catalogue only.
     *
     * @param array<int,array{id:int,lang:string,name:string,icon:string}> $demo
     * @param array<int,array{id:int,name:string,icon:string}> $site
     * @return array<int,int|null> Id of the catalogue => id of the site, null to add.
     */
    public static function matchFacilities(array $demo, array $site): array
    {
        $key = static function ($name): string {
            return mb_strtolower(trim((string) $name));
        };
        $byName = [];
        foreach ($site as $row) {
            if ($key($row['name']) !== '') {
                $byName[$key($row['name'])] = $byName[$key($row['name'])] ?? (int) $row['id'];
            }
        }
        $map = [];
        $taken = [];
        foreach ($demo as $row) {
            $id = (int) $row['id'];
            $map[$id] = $map[$id] ?? null;
            $found = $byName[$key($row['name'])] ?? null;
            if ($map[$id] === null && $found !== null && !isset($taken[$found])) {
                $map[$id] = $found;
                $taken[$found] = true;
            }
        }

        return $map;
    }

    /**
     * @return array<int,int> Facility of the catalogue => facility of the site, added when missing.
     */
    private function facilities(): array
    {
        $demo = $this->catalog['facilities'] ?? [];
        $map = self::matchFacilities($demo, $this->rows('SELECT id, name, icon FROM pm_facility'));
        foreach ($map as $id => $siteId) {
            if ($siteId !== null) {
                continue;
            }
            $newId = (int) $this->scalar('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_facility');
            $rank = (int) $this->scalar('SELECT COALESCE(MAX(`rank`), 0) + 1 FROM pm_facility');
            foreach (self::byLanguage(array_values(array_filter($demo, static function (array $row) use ($id) {
                return (int) $row['id'] === $id;
            })), $this->languages)[$id] ?? [] as $lang => $row) {
                $this->insert('pm_facility', ['id' => $newId, 'lang' => $lang, 'name' => $row['name'], 'icon' => $row['icon'], 'checked' => 1, 'rank' => $rank]);
            }
            $map[$id] = $newId;
        }

        return array_map('intval', $map);
    }

    /**
     * @return array<int,int> Theme of the catalogue => tag of the site, added when missing.
     */
    private function themes(): array
    {
        $demo = $this->catalog['themes'] ?? [];
        $site = [];
        foreach ($this->rows('SELECT id, value FROM pm_tag') as $row) {
            $site[mb_strtolower(trim((string) $row['value']))] = $site[mb_strtolower(trim((string) $row['value']))] ?? (int) $row['id'];
        }
        $map = [];
        foreach (self::byLanguage($demo, $this->languages) as $id => $versions) {
            foreach ($versions as $row) {
                if (isset($site[mb_strtolower(trim((string) $row['value']))])) {
                    $map[$id] = $site[mb_strtolower(trim((string) $row['value']))];
                    continue 2;
                }
            }
            $newId = (int) $this->scalar('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_tag');
            $rank = (int) $this->scalar('SELECT COALESCE(MAX(`rank`), 0) + 1 FROM pm_tag');
            foreach ($versions as $lang => $row) {
                $this->insert('pm_tag', ['id' => $newId, 'lang' => $lang, 'value' => $row['value'], 'pages' => '', 'checked' => 1, 'rank' => $rank]);
            }
            $map[$id] = $newId;
        }

        return $map;
    }

    private function photos(): void
    {
        foreach (self::PHOTOS as $table => $prefix) {
            $module = substr($table, 3);
            foreach (array_unique(array_map(static function (array $row): int {
                return (int) $row['id'];
            }, $this->catalog['tables'][$table] ?? [])) as $id) {
                if ((int) $this->scalar('SELECT COUNT(*) FROM ' . $table . '_file WHERE id_item = :id', [':id' => $id]) === 0) {
                    $this->media->attach($module, $id, $this->media->keys($prefix . '-' . $id), array_keys($this->languages));
                }
            }
        }
    }

    /**
     * The featured destinations on the home page, just after the stay search.
     */
    private function featuredDestinations(): void
    {
        // A catalogue without destinations, such as the one of Panda Resort, features none.
        if (($this->catalog['tables']['pm_destination'] ?? []) === []) {
            return;
        }
        if ((int) $this->scalar("SELECT COUNT(*) FROM pm_widget WHERE type = 'multiresorts_featured_destinations'") > 0) {
            return;
        }
        $search = $this->rows("SELECT `rank`, pages FROM pm_widget WHERE type = 'multiresorts_search' AND pos = 'main_before' ORDER BY id LIMIT 1");
        if ($search === []) {
            return;
        }
        $id = (int) $this->scalar('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_widget');
        $titles = ['fr' => ['Où partir ?', 'Destinations'], 'en' => ['Where to next?', 'Destinations']];
        foreach ($this->languages as $lang => $code) {
            [$title, $subtitle] = $titles[$code] ?? $titles['en'];
            $this->insert('pm_widget', [
                'id' => $id, 'lang' => $lang, 'title' => $title, 'subtitle' => $subtitle, 'showtitle' => 1, 'pos' => 'main_before',
                'allpages' => 0, 'pages' => (string) $search[0]['pages'], 'type' => 'multiresorts_featured_destinations',
                'class' => '', 'content' => '', 'checked' => 1, 'rank' => (int) $search[0]['rank']
            ]);
        }
    }

    /**
     * @return array<string,true> Columns of a table.
     */
    private function columns(string $table): array
    {
        $columns = [];
        foreach ($this->rows('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table', [':table' => $table]) as $row) {
            $columns[(string) $row['COLUMN_NAME']] = true;
        }

        return $columns;
    }

    /**
     * Insert a row unless one has its id (and language).
     */
    private function insert(string $table, array $row): bool
    {
        if (!preg_match('/^pm_[a-z_]+$/', $table) || $row === []) {
            return false;
        }
        $where = isset($row['lang']) ? 'id = :id AND lang = :lang' : 'id = :id';
        $params = [':id' => $row['id']] + (isset($row['lang']) ? [':lang' => $row['lang']] : []);
        if ($this->scalar('SELECT 1 FROM ' . $table . ' WHERE ' . $where, $params) !== false) {
            return false;
        }
        $names = array_keys($row);
        foreach ($names as $name) {
            if (!preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
                return false;
            }
        }
        $statement = $this->db->prepare(
            'INSERT INTO ' . $table . ' (`' . implode('`, `', $names) . '`) VALUES (:' . implode(', :', $names) . ')'
        );
        $values = [];
        foreach ($row as $name => $value) {
            $values[':' . $name] = is_bool($value) ? (int) $value : $value;
        }

        return $statement->execute($values);
    }

    private function rows(string $sql, array $params = []): array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function scalar(string $sql, array $params = [])
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);

        return $statement->fetchColumn();
    }
}
