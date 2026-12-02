<?php

namespace DevCarl\Extensions\Multiresorts\Setup;

use DevCarl\Common\Services\OptionStore;
use DevCarl\Common\Utils\DbUtils;
use DevCarl\Extensions\Multiresorts\Demo\NewSite;
use DevCarl\Extensions\Multiresorts\Settings;
use PDO;

/**
 * On a site that has its own content (Demo\NewSite), nothing of the extension
 * shows before a property is published. Installed there for the first time,
 * the extension puts the pages it created and its widgets out of sight (not
 * published): DevCarl CMS then leaves their entries out of the menus and
 * their addresses out of the sitemap, and the home page keeps its blocks.
 *
 * The first property published brings everything back, without screens to go
 * through: each page or widget as soon as what it shows exists (a published
 * hotel; for the Destinations page and block, also a published destination;
 * for the Activities page, also a published activity, with its entry in the
 * main menu). A page or widget the administration published, archived or
 * deleted meanwhile is left as it is.
 *
 * A new site shows everything at once, and an update of the extension never
 * puts anything out of sight.
 */
final class WaitingContent
{
    /** Option (scope multiresorts): what waits, ['pages' => [id => page model], 'widgets' => [id => widget type]]. */
    public const OPTION = 'waiting_content';

    /** State of a page or widget that DevCarl CMS lists as not published. */
    private const NOT_PUBLISHED = 2;

    /** @var PDO|false */
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * admin.head action: every way of publishing a property (its form, its
     * list, the demo catalogue of the dashboard) ends on a screen of the
     * administration, which brings out what waited for it.
     */
    public function head($adminContext = null): void
    {
        if ($this->db instanceof PDO && self::waiting($this->db) !== []) {
            self::release($this->db);
        }
    }

    /**
     * Puts out of sight what the first installation of the extension created
     * on a site that has its own content (migration 0079, the last step of
     * that installation).
     *
     * @return array{pages:array<int,string>,widgets:array<int,string>}|array{} What now waits.
     */
    public static function hold(PDO $db): array
    {
        // The state of the extension is written once its migrations are applied: a row means an update.
        $installed = $db->query("SELECT 1 FROM pm_extension WHERE name = 'multiresorts'");
        if (($installed !== false && $installed->fetchColumn() !== false) || NewSite::check($db)) {
            return [];
        }
        $since = (int) $db->query("SELECT COALESCE(MIN(applied_at), 0) FROM pm_migration WHERE scope = 'multiresorts'")->fetchColumn();
        $waiting = self::select(
            $db->query('SELECT id, page_model, add_date FROM pm_page WHERE checked = 1')->fetchAll(PDO::FETCH_ASSOC),
            $db->query('SELECT id, type FROM pm_widget WHERE checked = 1')->fetchAll(PDO::FETCH_ASSOC),
            $since
        );
        if ($waiting['pages'] === [] && $waiting['widgets'] === []) {
            return [];
        }
        foreach (['pages' => 'pm_page', 'widgets' => 'pm_widget'] as $kind => $table) {
            $hide = $db->prepare('UPDATE ' . $table . ' SET checked = :state WHERE id = :id');
            foreach (array_keys($waiting[$kind]) as $id) {
                $hide->execute([':state' => self::NOT_PUBLISHED, ':id' => $id]);
            }
        }
        (new OptionStore($db))->set(Settings::SCOPE, self::OPTION, $waiting);

        return $waiting;
    }

    /**
     * Publishes what waited and may now show.
     *
     * @return array{pages:array<int,string>,widgets:array<int,string>}|array{} What was published.
     */
    public static function release(PDO $db): array
    {
        $waiting = self::waiting($db);
        if ($waiting === []) {
            return [];
        }
        $due = self::due($waiting, [
            'hotel' => self::anyPublished($db, 'pm_hotel', 'hotel'),
            'destination' => self::anyPublished($db, 'pm_destination', 'destination'),
            'activity' => self::anyPublished($db, 'pm_hotel_activity', 'hotel_activity')
        ]);
        if ($due['pages'] === [] && $due['widgets'] === []) {
            return [];
        }
        foreach (['pages' => 'pm_page', 'widgets' => 'pm_widget'] as $kind => $table) {
            $show = $db->prepare('UPDATE ' . $table . ' SET checked = 1 WHERE id = :id AND checked = :state');
            foreach (array_keys($due[$kind]) as $id) {
                $show->execute([':id' => $id, ':state' => self::NOT_PUBLISHED]);
                unset($waiting[$kind][$id]);
            }
        }
        foreach ($due['pages'] as $id => $model) {
            if ($model === 'multiresorts_activities') {
                self::activitiesMenu($db, $id);
            }
        }
        $store = new OptionStore($db);
        if ($waiting['pages'] === [] && $waiting['widgets'] === []) {
            $store->delete(Settings::SCOPE, self::OPTION);
        } else {
            $store->set(Settings::SCOPE, self::OPTION, $waiting);
        }

        return $due;
    }

    /**
     * @return array{pages:array<int,string>,widgets:array<int,string>}|array{} What waits, empty when nothing does.
     */
    public static function waiting(PDO $db): array
    {
        // Read alone: every screen of the administration asks, and the scope holds the report of an import.
        $statement = $db->prepare('SELECT value FROM pm_option WHERE scope = :scope AND name = :name');
        $value = $statement !== false && $statement->execute([':scope' => Settings::SCOPE, ':name' => self::OPTION])
            ? json_decode((string) $statement->fetchColumn(), true)
            : null;
        $waiting = ['pages' => [], 'widgets' => []];
        foreach (array_keys($waiting) as $kind) {
            foreach ((array) (is_array($value) ? ($value[$kind] ?? []) : []) as $id => $name) {
                if ((int) $id > 0 && is_string($name)) {
                    $waiting[$kind][(int) $id] = $name;
                }
            }
        }

        return $waiting['pages'] === [] && $waiting['widgets'] === [] ? [] : $waiting;
    }

    /**
     * What the first installation put on the site and a visitor would see:
     * the pages of the models of the extension, the pages of DevCarl CMS it
     * created for its customers (My account, privacy policy of a site that
     * had none), from the time of its first migration, and its widgets.
     *
     * @param array<int,array<string,mixed>> $pages Published pages (id, page_model, add_date), one row per language.
     * @param array<int,array<string,mixed>> $widgets Published widgets (id, type), one row per language.
     * @param int $since Time of the first migration of the installation.
     * @return array{pages:array<int,string>,widgets:array<int,string>}
     */
    public static function select(array $pages, array $widgets, int $since): array
    {
        $selected = ['pages' => [], 'widgets' => []];
        foreach ($pages as $page) {
            $model = (string) ($page['page_model'] ?? '');
            if (strpos($model, 'multiresorts_') === 0
                || ($since > 0 && in_array($model, ['signup', 'privacy'], true) && (int) ($page['add_date'] ?? 0) >= $since)) {
                $selected['pages'][(int) $page['id']] = $model;
            }
        }
        foreach ($widgets as $widget) {
            $type = (string) ($widget['type'] ?? '');
            if (strpos($type, 'multiresorts_') === 0) {
                $selected['widgets'][(int) $widget['id']] = $type;
            }
        }
        ksort($selected['pages']);
        ksort($selected['widgets']);

        return $selected;
    }

    /**
     * Puts out of sight pages and widgets that must wait for what they show, then publishes those that may show
     * already: the Destinations page and block of a site of Panda Resort that becomes Multi Resorts (EditionSite).
     *
     * @param array<int,string> $pages Page id => page model.
     * @param array<int,string> $widgets Widget id => widget type.
     */
    public static function wait(PDO $db, array $pages, array $widgets): void
    {
        if ($pages === [] && $widgets === []) {
            return;
        }
        $waiting = self::waiting($db) ?: ['pages' => [], 'widgets' => []];
        foreach (['pages' => [$pages, 'pm_page'], 'widgets' => [$widgets, 'pm_widget']] as $kind => [$items, $table]) {
            $hide = $db->prepare('UPDATE ' . $table . ' SET checked = :state WHERE id = :id');
            foreach ($items as $id => $name) {
                $hide->execute([':state' => self::NOT_PUBLISHED, ':id' => (int) $id]);
                $waiting[$kind][(int) $id] = (string) $name;
            }
        }
        (new OptionStore($db))->set(Settings::SCOPE, self::OPTION, $waiting);
        self::release($db);
    }

    /**
     * What may show now, from the kinds of items that have a published one.
     *
     * @param array{pages:array<int,string>,widgets:array<int,string>} $waiting
     * @param array<string,bool> $published Kind (hotel, destination, activity) => whether one is published.
     * @return array{pages:array<int,string>,widgets:array<int,string>}
     */
    public static function due(array $waiting, array $published): array
    {
        $due = ['pages' => [], 'widgets' => []];
        foreach (array_keys($due) as $kind) {
            foreach ($waiting[$kind] ?? [] as $id => $name) {
                $ready = true;
                foreach (self::needs($name) as $needed) {
                    $ready = $ready && !empty($published[$needed]);
                }
                if ($ready) {
                    $due[$kind][$id] = $name;
                }
            }
        }

        return $due;
    }

    /**
     * Kinds of items a page model or a widget type shows: nothing without a
     * published hotel, and a list of destinations or activities not before
     * there is one to show.
     *
     * @return string[]
     */
    public static function needs(string $name): array
    {
        if (in_array($name, ['multiresorts_destinations', 'multiresorts_featured_destinations'], true)) {
            return ['hotel', 'destination'];
        }
        if ($name === 'multiresorts_activities') {
            return ['hotel', 'activity'];
        }

        return ['hotel'];
    }

    private static function anyPublished(PDO $db, string $table, string $module): bool
    {
        $trash = DbUtils::dbTrashExclusion($db, $module, $table);
        $statement = $db->query('SELECT 1 FROM ' . $table . ' WHERE checked = 1' . ($trash !== '' ? ' AND ' . $trash : '') . ' LIMIT 1');

        return $statement !== false && $statement->fetchColumn() !== false;
    }

    /**
     * The Activities page in the main menu, after the Destinations, unless an
     * entry already leads to it: the installation left it out of the menu,
     * the site having no activity then.
     */
    private static function activitiesMenu(PDO $db, int $pageId): void
    {
        $linked = $db->prepare("SELECT 1 FROM pm_menu WHERE item_type = 'page' AND id_item = :page LIMIT 1");
        $linked->execute([':page' => $pageId]);
        if ($linked->fetchColumn() !== false) {
            return;
        }
        $names = $db->prepare('SELECT lang, name FROM pm_page WHERE id = :page');
        $names->execute([':page' => $pageId]);
        $destinations = $db->query(
            "SELECT m.`rank` FROM pm_menu m INNER JOIN pm_page p ON p.id = m.id_item AND p.lang = m.lang"
            . " WHERE m.item_type = 'page' AND m.main = 1 AND p.page_model = 'multiresorts_destinations' ORDER BY m.id LIMIT 1"
        )->fetchColumn();
        $rank = $destinations !== false ? (int) $destinations : (int) $db->query('SELECT COALESCE(MAX(`rank`), 0) + 1 FROM pm_menu')->fetchColumn();
        $id = (int) $db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_menu')->fetchColumn();
        $insert = $db->prepare(
            'INSERT INTO pm_menu (id, lang, name, title, id_parent, item_type, id_item, url, main, footer, checked, `rank`)'
            . " VALUES (:id, :lang, :name, '', NULL, 'page', :page, '', 1, 0, 1, :rank)"
        );
        foreach ($names->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $insert->execute([':id' => $id, ':lang' => (int) $row['lang'], ':name' => (string) $row['name'], ':page' => $pageId, ':rank' => $rank]);
        }
    }
}
