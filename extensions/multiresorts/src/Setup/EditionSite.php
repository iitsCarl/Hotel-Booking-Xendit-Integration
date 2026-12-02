<?php

namespace DevCarl\Extensions\Multiresorts\Setup;

use DevCarl\Common\Services\OptionStore;
use DevCarl\Extensions\Multiresorts\Edition;
use DevCarl\Extensions\Multiresorts\Settings;
use PDO;

/**
 * The site in the words of its edition. Panda Resort shows its property on the page of the hotels, named Rooms as
 * in Panda Resort 8, leaves the Destinations page out of sight, and features its rooms on the home page instead of
 * the hotels. When the files of Multi Resorts are uploaded over a site of Panda Resort, it becomes a site of Multi
 * Resorts: the page of the hotels takes back its name and its address, the home page features the hotels again, and
 * the Destinations page, with a block of the destinations after the stay search, waits for the first destination
 * published (WaitingContent), as on any site of Multi Resorts that has its own content.
 *
 * Set when the extension is installed (migration 0080), then by the first screen of the administration after the
 * edition changed. Only what still has the words of the other edition changes: a page, a menu entry or a block
 * renamed in the administration, a page it published or put out of sight, are left as they are. A site that was
 * always Multi Resorts never changes.
 */
final class EditionSite
{
    /** Option (scope multiresorts): ['edition' => the edition of the site, 'hidden' => ids of the pages it put out of sight]. */
    public const OPTION = 'edition_site';
    public const HOTELS_PAGE = 'multiresorts_hotels';
    public const DESTINATIONS_PAGE = 'multiresorts_destinations';
    public const FEATURED_HOTELS = 'multiresorts_featured_hotels';
    public const FEATURED_ROOMS = 'multiresorts_featured_rooms';
    public const FEATURED_DESTINATIONS = 'multiresorts_featured_destinations';
    /** Title and subtitle of the block of the destinations, by language tag (DemoCatalog::featuredDestinations()). */
    public const DESTINATIONS_BLOCK = ['fr' => ['Où partir ?', 'Destinations'], '*' => ['Where to next?', 'Destinations']];

    /** Name of the page of the hotels in each edition, by language tag ("*": the other languages); Multi Resorts: migration 0008. */
    public const NAMES = [
        Edition::MULTI => ['fr' => 'Hôtels', 'es' => 'Hoteles', 'it' => 'Hotel', 'pt' => 'Hotéis', '*' => 'Hotels'],
        Edition::RESORT => ['fr' => 'Chambres', 'es' => 'Habitaciones', 'it' => 'Camere', 'pt' => 'Quartos', 'de' => 'Zimmer', 'nl' => 'Kamers', '*' => 'Rooms']
    ];

    /** Its alias, likewise. */
    public const ALIASES = [
        Edition::MULTI => ['*' => 'hotels'],
        Edition::RESORT => ['fr' => 'chambres', 'es' => 'habitaciones', 'it' => 'camere', 'pt' => 'quartos', 'de' => 'zimmer', 'nl' => 'kamers', '*' => 'rooms']
    ];

    /**
     * Title and subtitle of the featured block of the home page: the hotels of Multi Resorts (migration 0059), the
     * rooms of Panda Resort.
     */
    public const FEATURED = [
        Edition::MULTI => ['fr' => ['Nos adresses coup de cœur', 'Nos hôtels'], '*' => ['Our favourite places to stay', 'Our hotels']],
        Edition::RESORT => ['fr' => ['Nos chambres et suites', 'Séjournez chez nous'], '*' => ['Our rooms and suites', 'Stay with us']]
    ];

    /** State of a page that DevCarl CMS lists as not published. */
    private const NOT_PUBLISHED = 2;

    /** @var PDO|false */
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /** admin.head action: the first screen after the files of another edition were uploaded sets the site. */
    public function head($adminContext = null): void
    {
        if ($this->db instanceof PDO && (self::state($this->db)['edition'] ?? null) !== Edition::current()) {
            self::sync($this->db);
        }
    }

    /** Sets the site for the running edition, once. */
    public static function sync(PDO $db): void
    {
        $state = self::state($db);
        $from = is_string($state['edition'] ?? null) ? $state['edition'] : null;
        $to = Edition::current();
        if ($from === $to) {
            return;
        }
        $hidden = array_values(array_filter(array_map('intval', (array) ($state['hidden'] ?? [])), static function (int $id): bool {
            return $id > 0;
        }));
        $source = self::source($from, $to);
        if ($source !== null) {
            self::renamePages($db, $source, $to);
        }
        if ($to === Edition::RESORT) {
            // No destination in Panda Resort: its page goes out of sight, with its menu entries and its address in the sitemap.
            $published = $db->query("SELECT DISTINCT id FROM pm_page WHERE page_model = '" . self::DESTINATIONS_PAGE . "' AND checked = 1")->fetchAll(PDO::FETCH_COLUMN);
            $hide = $db->prepare('UPDATE pm_page SET checked = :state WHERE id = :id AND checked = 1');
            foreach ($published as $id) {
                $hide->execute([':state' => self::NOT_PUBLISHED, ':id' => (int) $id]);
                $hidden[] = (int) $id;
            }
            self::featureRooms($db);
        } elseif ($from === Edition::RESORT) {
            self::featureHotels($db);
            // The Destinations page, and a block of the destinations, wait for a destination: never an empty page.
            $pages = [];
            $still = $db->prepare('SELECT 1 FROM pm_page WHERE id = :id AND checked = :state LIMIT 1');
            foreach ($hidden as $id) {
                $still->execute([':id' => $id, ':state' => self::NOT_PUBLISHED]);
                if ($still->fetchColumn() !== false) {
                    $pages[$id] = self::DESTINATIONS_PAGE;
                }
            }
            WaitingContent::wait($db, $pages, self::destinationsBlock($db));
            $hidden = [];
        }
        (new OptionStore($db))->set(Settings::SCOPE, self::OPTION, ['edition' => $to, 'hidden' => array_values(array_unique($hidden))]);
    }

    /**
     * The edition whose words the site has, when it must take those of another: Multi Resorts on a site that
     * becomes Panda Resort (installed, its pages are those of Multi Resorts), Panda Resort on a site that leaves it.
     * Null on a site that was always Multi Resorts.
     */
    public static function source(?string $from, string $to): ?string
    {
        if ($from === $to) {
            return null;
        }
        if ($to === Edition::RESORT) {
            return Edition::MULTI;
        }

        return $from === Edition::RESORT ? Edition::RESORT : null;
    }

    /**
     * @return array{name:string,alias:string} The name and the alias of the page of the hotels in an edition and a
     *     language (its tag, "fr" or "fr-FR").
     */
    public static function words(string $edition, string $tag): array
    {
        $language = self::language($tag);
        $names = self::NAMES[$edition] ?? self::NAMES[Edition::MULTI];
        $aliases = self::ALIASES[$edition] ?? self::ALIASES[Edition::MULTI];

        return ['name' => $names[$language] ?? $names['*'], 'alias' => $aliases[$language] ?? $aliases['*']];
    }

    /** @return array{0:string,1:string} The title and the subtitle of the featured block of the home page in an edition and a language. */
    public static function featured(string $edition, string $tag): array
    {
        $titles = self::FEATURED[$edition] ?? self::FEATURED[Edition::MULTI];

        return $titles[self::language($tag)] ?? $titles['*'];
    }

    /** The page of the hotels, its menu entries and its address, in the words of the edition. */
    private static function renamePages(PDO $db, string $source, string $to): void
    {
        $pages = $db->query(
            'SELECT p.id, p.lang, l.tag, p.name, p.alias FROM pm_page p JOIN pm_lang l ON l.id = p.lang'
            . " WHERE p.page_model = '" . self::HOTELS_PAGE . "'"
        )->fetchAll(PDO::FETCH_ASSOC);
        $rename = $db->prepare('UPDATE pm_page SET name = :name WHERE id = :id AND lang = :lang AND name = :old');
        $retitle = $db->prepare('UPDATE pm_page SET title = :title WHERE id = :id AND lang = :lang AND title = :old');
        $realias = $db->prepare('UPDATE pm_page SET alias = :alias WHERE id = :id AND lang = :lang AND alias = :old');
        $menu = $db->prepare("UPDATE pm_menu SET name = :name WHERE item_type = 'page' AND id_item = :id AND lang = :lang AND name = :old");
        $taken = $db->prepare('SELECT 1 FROM pm_page WHERE lang = :lang AND alias = :alias AND id != :id LIMIT 1');
        foreach ($pages as $page) {
            $old = self::words($source, (string) $page['tag']);
            $new = self::words($to, (string) $page['tag']);
            // A page renamed in the administration keeps its name, its address and its menu entries.
            if ((string) $page['name'] !== $old['name']) {
                continue;
            }
            $key = [':id' => (int) $page['id'], ':lang' => (int) $page['lang']];
            $rename->execute($key + [':name' => $new['name'], ':old' => $old['name']]);
            $retitle->execute($key + [':title' => $new['name'], ':old' => $old['name']]);
            $menu->execute($key + [':name' => $new['name'], ':old' => $old['name']]);
            if (preg_match('/^' . preg_quote($old['alias'], '/') . '(-\d+)?$/', (string) $page['alias']) === 1) {
                $alias = $new['alias'];
                for ($suffix = 2; ; $suffix++) {
                    $taken->execute($key + [':alias' => $alias]);
                    if ($taken->fetchColumn() === false) {
                        break;
                    }
                    $alias = $new['alias'] . '-' . $suffix;
                }
                $realias->execute($key + [':alias' => $alias, ':old' => (string) $page['alias']]);
            }
        }
    }

    /**
     * The featured hotels of the home page (migration 0059) become the featured rooms, at the same place: Panda
     * Resort has one hotel to show, and its rooms. Their title changes when it is still the one of Multi Resorts.
     */
    private static function featureRooms(PDO $db): void
    {
        $blocks = $db->query(
            'SELECT w.id, w.lang, l.tag, w.title, w.subtitle FROM pm_widget w JOIN pm_lang l ON l.id = w.lang'
            . " WHERE w.type = '" . self::FEATURED_HOTELS . "'"
        )->fetchAll(PDO::FETCH_ASSOC);
        $retype = $db->prepare('UPDATE pm_widget SET type = :type WHERE id = :id AND lang = :lang');
        $retitle = $db->prepare('UPDATE pm_widget SET title = :title, subtitle = :subtitle WHERE id = :id AND lang = :lang AND title = :old');
        foreach ($blocks as $block) {
            $key = [':id' => (int) $block['id'], ':lang' => (int) $block['lang']];
            $retype->execute($key + [':type' => self::FEATURED_ROOMS]);
            [$title, $subtitle] = self::featured(Edition::RESORT, (string) $block['tag']);
            $retitle->execute($key + [':title' => $title, ':subtitle' => $subtitle, ':old' => self::featured(Edition::MULTI, (string) $block['tag'])[0]]);
        }
    }

    /**
     * The featured rooms Panda Resort put on the home page become the featured hotels again, at the same place, when
     * their title is still the one of Panda Resort: a block the administration renamed is the site's own.
     */
    private static function featureHotels(PDO $db): void
    {
        $blocks = $db->query(
            'SELECT w.id, w.lang, l.tag, w.title FROM pm_widget w JOIN pm_lang l ON l.id = w.lang'
            . " WHERE w.type = '" . self::FEATURED_ROOMS . "'"
        )->fetchAll(PDO::FETCH_ASSOC);
        $ours = [];
        foreach ($blocks as $block) {
            $ours[(int) $block['id']] = ($ours[(int) $block['id']] ?? true) && (string) $block['title'] === self::featured(Edition::RESORT, (string) $block['tag'])[0];
        }
        $retype = $db->prepare('UPDATE pm_widget SET type = :type, title = :title, subtitle = :subtitle WHERE id = :id AND lang = :lang');
        foreach ($blocks as $block) {
            if ($ours[(int) $block['id']]) {
                [$title, $subtitle] = self::featured(Edition::MULTI, (string) $block['tag']);
                $retype->execute([':type' => self::FEATURED_HOTELS, ':title' => $title, ':subtitle' => $subtitle, ':id' => (int) $block['id'], ':lang' => (int) $block['lang']]);
            }
        }
    }

    /**
     * The block of the destinations on the home page, just after the stay search, as the demo of Multi Resorts has
     * it, when the site has none: out of sight until a destination is published.
     *
     * @return array<int,string> The block created (id => type), to wait.
     */
    private static function destinationsBlock(PDO $db): array
    {
        if ((int) $db->query("SELECT COUNT(*) FROM pm_widget WHERE type = '" . self::FEATURED_DESTINATIONS . "'")->fetchColumn() > 0) {
            return [];
        }
        $search = $db->query("SELECT `rank`, pages FROM pm_widget WHERE type = 'multiresorts_search' AND pos = 'main_before' ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if (!is_array($search)) {
            return [];
        }
        $id = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_widget')->fetchColumn();
        $insert = $db->prepare(
            'INSERT INTO pm_widget (id, lang, title, subtitle, showtitle, pos, allpages, pages, type, class, content, checked, `rank`)'
            . " VALUES (:id, :lang, :title, :subtitle, 1, 'main_before', 0, :pages, :type, '', '', :state, :rank)"
        );
        foreach ($db->query('SELECT id, tag FROM pm_lang')->fetchAll(PDO::FETCH_ASSOC) as $language) {
            [$title, $subtitle] = self::DESTINATIONS_BLOCK[self::language((string) $language['tag'])] ?? self::DESTINATIONS_BLOCK['*'];
            $insert->execute([
                ':id' => $id, ':lang' => (int) $language['id'], ':title' => $title, ':subtitle' => $subtitle, ':pages' => (string) $search['pages'],
                ':type' => self::FEATURED_DESTINATIONS, ':state' => self::NOT_PUBLISHED, ':rank' => (int) $search['rank']
            ]);
        }

        return [$id => self::FEATURED_DESTINATIONS];
    }

    private static function language(string $tag): string
    {
        return strtolower(substr($tag, 0, 2));
    }

    /** @return array<string,mixed> The option, read alone: every screen of the administration asks. */
    private static function state(PDO $db): array
    {
        $statement = $db->prepare('SELECT value FROM pm_option WHERE scope = :scope AND name = :name');
        $value = $statement !== false && $statement->execute([':scope' => Settings::SCOPE, ':name' => self::OPTION])
            ? json_decode((string) $statement->fetchColumn(), true)
            : null;

        return is_array($value) ? $value : [];
    }
}
