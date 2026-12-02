<?php

namespace DevCarl\Extensions\Multiresorts\Import\Legacy;

use DevCarl\Common\Services\OptionStore;
use DevCarl\Common\Utils\AuthUtils;
use DevCarl\Extensions\Multiresorts\Calendars\CalendarPlatform;
use DevCarl\Extensions\Multiresorts\Demo\NewSite;
use DevCarl\Extensions\Multiresorts\Edition;
use DevCarl\Extensions\Multiresorts\Pricing\Stay;
use DevCarl\Extensions\Multiresorts\Repositories\BookingRepository;
use DevCarl\Extensions\Multiresorts\Settings;
use PDO;
use RuntimeException;

/**
 * Imports a legacy Panda Multi Resorts site into this one, step by step
 * (docs/IMPORT_LEGACY.md). The old site is only read; this site must be new
 * (targetProblem()): its demo catalogue and content are replaced. Each step
 * is replayable: an item already imported (pm_import_map) is skipped.
 *
 * A legacy Panda Resort site, of one hotel, is the same database without the
 * tables of the hotels and destinations: its property is created from its
 * settings and home page (createProperty()), and all its items belong to it.
 */
final class LegacyImporter
{
    public const STEPS = ['prepare', 'languages', 'users', 'catalogue', 'rates', 'extras', 'activities', 'bookings', 'content', 'settings', 'finish'];

    /** Option (scope multiresorts) keeping what each step imported and its notes. */
    public const REPORT = 'import_report';

    /** Settings of DevCarl CMS the old site had under the same name (config/config.php). */
    private const CORE_SETTINGS = ['SITE_TITLE', 'TIME_ZONE', 'DATE_FORMAT', 'TIME_FORMAT', 'CURRENCY_ENABLED', 'CURRENCY_POS', 'LANG_ENABLED',
        'ADMIN_LANG_FILE', 'ENABLE_COOKIES_NOTICE', 'OWNER', 'EMAIL', 'ADDRESS', 'PHONE', 'MOBILE', 'FAX', 'SENDER_EMAIL', 'SENDER_NAME',
        'USE_SMTP', 'SMTP_SECURITY', 'SMTP_AUTH', 'SMTP_HOST', 'SMTP_USER', 'SMTP_PASS', 'SMTP_PORT', 'GMAPS_API_KEY'];

    /** Legacy page models => models of the pages of this site that take their place (null: none). */
    private const PAGE_MODELS = [
        'home' => 'home', 'contact' => 'contact', 'search' => 'search', '404' => '404', 'blog' => 'blog', 'account' => 'signup',
        'hotels' => 'multiresorts_hotels', 'destinations' => 'multiresorts_destinations', 'booking' => 'multiresorts_booking',
        'activities' => 'multiresorts_activities', 'hotels-map' => 'multiresorts_hotels', 'rooms' => 'multiresorts_hotels', 'details' => 'multiresorts_booking',
        'summary' => 'multiresorts_booking', 'payment' => 'multiresorts_booking', 'booking-activities' => 'multiresorts_booking', 'sitemap' => null
    ];
    /** Legacy page models whose texts go to the page of this site (the others were steps of a page here). */
    private const PAGE_TEXTS = ['home', 'contact', 'search', '404', 'blog', 'account', 'hotels', 'destinations', 'booking', 'activities', 'rooms'];
    /** Article models of the theme of this site. */
    private const ARTICLE_MODELS = ['article', 'article-blog'];

    /** Catalogue tables of this site emptied before the import (its demo content). */
    private const DEMO_TABLES = [
        'pm_hotel_activity_session', 'pm_hotel_activity_file', 'pm_hotel_activity', 'pm_coupon', 'pm_service', 'pm_tax_hotel', 'pm_tax',
        'pm_restriction', 'pm_rate_plan', 'pm_rate', 'pm_room_calendar_log', 'pm_room_calendar', 'pm_room_closing', 'pm_room_file', 'pm_room',
        'pm_hotel_file', 'pm_hotel', 'pm_destination_file', 'pm_destination', 'pm_facility_file', 'pm_facility'
    ];
    private const DEMO_MEDIA = ['hotel_activity', 'room', 'hotel', 'destination', 'facility'];

    /**
     * What the import replaces, as the screen counts it before the start:
     * kind => [table of this site, condition, table of the old site whose
     * content replaces it ('' for the catalogue, always replaced)].
     */
    private const REPLACED = [
        'hotel' => ['pm_hotel', '', ''],
        'destination' => ['pm_destination', '', ''],
        'room' => ['pm_room', '', ''],
        'activity' => ['pm_hotel_activity', '', ''],
        'facility' => ['pm_facility', '', ''],
        'tax' => ['pm_tax', '', ''],
        'service' => ['pm_service', '', ''],
        'coupon' => ['pm_coupon', '', ''],
        'article' => ['pm_article', '', 'pm_article'],
        'comment' => ['pm_comment', "item_type = 'article'", 'pm_article'],
        'slide' => ['pm_slide', '', 'pm_slide'],
        'popup' => ['pm_popup', '', 'pm_popup'],
        'tag' => ['pm_tag', '', 'pm_tag'],
        'location' => ['pm_location', '', 'pm_location'],
        'currency' => ['pm_currency', '', 'pm_currency'],
        'social' => ['pm_social', '', 'pm_social']
    ];

    /** @var LegacySource */
    private $source;
    /** @var ImportWriter */
    private $writer;
    /** @var array<int,int> Legacy language id => language id here. */
    private $languages = [];
    /** @var array<int,string> Language id here => tag. */
    private $tags = [];
    /** @var int Main language here. */
    private $mainLang = 0;
    /** @var array<int,float> Legacy tax id => value (percent). */
    private $taxValues = [];
    /** @var float Time (microtime) after which a long step pauses, 0 for none. */
    private $deadline = 0.0;
    /** @var bool Whether the last step run went to its end. */
    private $complete = true;

    public function __construct(LegacySource $source, ImportWriter $writer)
    {
        $this->source = $source;
        $this->writer = $writer;
    }

    /**
     * Runs a step of the import, in a transaction: a step that fails leaves
     * nothing half written, and can be run again. What it imported and its
     * notes are kept in the report.
     *
     * The steps whose length grows with the old site (accounts, bookings)
     * pause once $seconds have passed, after an item at least: complete()
     * then tells that the step has to be run again to go on, as the
     * administration screen does within the time of a request.
     *
     * @return array<string,int> What the step has imported so far, by kind.
     */
    public function run(string $step, float $seconds = 0.0): array
    {
        if (!in_array($step, self::STEPS, true)) {
            throw new RuntimeException('unknown_step');
        }
        if ($step !== 'prepare') {
            $this->loadLanguages();
        }
        $this->deadline = $seconds > 0 ? microtime(true) + $seconds : 0.0;
        $this->complete = true;
        $db = $this->writer->db();
        $notes = count($this->writer->notes());
        $transaction = !$this->writer->isDryRun() && $db->beginTransaction();
        try {
            $counts = $this->{'step' . ucfirst($step)}();
            if (!$this->writer->isDryRun()) {
                $store = new OptionStore($db);
                $report = $this->report();
                $previous = $report['steps'][$step] ?? null;
                $stepNotes = array_slice($this->writer->notes(), $notes);
                if (is_array($previous)) {
                    // A step going on after a pause adds up its counts; a step run again
                    // (nothing new to import) keeps them. Its notes are kept once.
                    $paused = empty($previous['complete']);
                    foreach ((array) ($previous['counts'] ?? []) as $kind => $count) {
                        $counts[$kind] = $paused ? ($counts[$kind] ?? 0) + (int) $count : max($counts[$kind] ?? 0, (int) $count);
                    }
                    $unique = [];
                    foreach (array_merge((array) ($previous['notes'] ?? []), $stepNotes) as $note) {
                        $unique[(string) json_encode($note)] = $note;
                    }
                    $stepNotes = array_values($unique);
                }
                $report['steps'][$step] = ['date' => time(), 'complete' => $this->complete, 'counts' => $counts, 'notes' => $stepNotes];
                $report['source'] = $report['source'] ?? ['title' => (string) $this->source->setting('SITE_TITLE', ''), 'date' => time()];
                if ($step === 'finish') {
                    $report['finished'] = time();
                }
                $store->set(Settings::SCOPE, self::REPORT, $report);
            }
            if ($transaction) {
                $db->commit();
            }
        } catch (\Throwable $exception) {
            if ($transaction && $db->inTransaction()) {
                $db->rollBack();
            }
            $this->writer->forget();
            throw $exception instanceof RuntimeException ? $exception : new RuntimeException($exception->getMessage(), 0, $exception);
        }

        return $counts;
    }

    /**
     * Whether the last step run went to its end, or paused (run it again).
     */
    public function complete(): bool
    {
        return $this->complete;
    }

    /**
     * The report kept on this site: source, steps (date, complete, counts, notes), finished.
     */
    public function report(): array
    {
        $report = (new OptionStore($this->writer->db()))->get(Settings::SCOPE, self::REPORT, []);

        return is_array($report) ? $report : [];
    }

    /**
     * First step not done yet, null when the import is over.
     */
    public function nextStep(): ?string
    {
        $steps = $this->report()['steps'] ?? [];
        foreach (self::STEPS as $step) {
            if (empty($steps[$step]['complete'])) {
                return $step;
            }
        }

        return null;
    }

    /**
     * Items done and to do of a step that goes by batches.
     *
     * @return array{done:int,total:int}|null
     */
    public function progress(string $step): ?array
    {
        $sources = ['users' => ['pm_user', ['pm_user']], 'bookings' => ['pm_booking', ['pm_booking', 'pm_booking_skipped']]];
        if (!isset($sources[$step])) {
            return null;
        }
        [$table, $mapped] = $sources[$step];
        $total = $this->source->count($table);

        return ['done' => min($total, $this->writer->countMapped($mapped)), 'total' => $total];
    }

    /**
     * Why this site cannot receive the old one, or null. The import replaces
     * the content of the site: it only goes into a new site (NewSite, its
     * home page still the sample of DevCarl CMS or the demo), and a site that
     * took bookings of its own is not new either. Panda Resort manages one
     * property: an old site of several hotels goes into Panda Multi Resorts.
     * An import already started goes on, whatever the site shows since.
     */
    public function targetProblem(): ?string
    {
        if (!empty($this->report()['steps'])) {
            return null;
        }
        if (Edition::isResort() && $this->source->hasTable('pm_hotel')
            && (int) $this->source->db()->query('SELECT COUNT(DISTINCT id) FROM pm_hotel')->fetchColumn() > 1) {
            return 'several_hotels';
        }
        $db = $this->writer->db();
        if (!NewSite::check($db)) {
            return 'site_has_content';
        }
        if ($this->writer->hasTable('pm_booking') && (int) $db->query('SELECT COUNT(*) FROM pm_booking')->fetchColumn() > 0
            && $this->writer->countMapped(['pm_booking']) === 0) {
            return 'site_not_new';
        }

        return null;
    }

    /**
     * What the import replaces on this site, with the number of its items:
     * its catalogue, and each kind of content the old site has some of.
     *
     * @return array<string,int> Kind (hotel, article...) => items of this site.
     */
    public function replaced(): array
    {
        $db = $this->writer->db();
        $site = [];
        foreach (self::REPLACED as $kind => [$table, $where]) {
            if ($this->writer->hasTable($table)) {
                $site[$kind] = (int) $db->query('SELECT COUNT(DISTINCT id) FROM `' . $table . '`' . ($where !== '' ? ' WHERE ' . $where : ''))->fetchColumn();
            }
        }
        $source = [];
        foreach (array_unique(array_column(self::REPLACED, 2)) as $table) {
            if ($table !== '' && $this->source->hasTable($table)) {
                $source[$table] = $this->source->count($table);
            }
        }

        return self::replacedItems($site, $source);
    }

    /**
     * @param array<string,int> $site Kind => items of this site.
     * @param array<string,int> $source Table of the old site => rows.
     * @return array<string,int> The kinds replaced, in the order of REPLACED, without those this site has none of.
     */
    public static function replacedItems(array $site, array $source): array
    {
        $replaced = [];
        foreach (self::REPLACED as $kind => [, , $sourceTable]) {
            // The catalogue always goes; the content of a kind only when the old site has some.
            if (($site[$kind] ?? 0) > 0 && ($sourceTable === '' || ($source[$sourceTable] ?? 0) > 0)) {
                $replaced[$kind] = (int) $site[$kind];
            }
        }

        return $replaced;
    }

    /**
     * Whether a step going by batches has to pause, after an item at least.
     */
    private function pause(int $done): bool
    {
        if ($done > 0 && $this->deadline > 0 && microtime(true) >= $this->deadline) {
            $this->complete = false;
            return true;
        }

        return false;
    }

    /**
     * What the old site holds, before anything is written.
     *
     * @return array<string,int>
     */
    public function inventory(): array
    {
        $counts = [];
        foreach (['pm_lang', 'pm_user', 'pm_destination', 'pm_hotel', 'pm_room', 'pm_facility', 'pm_package', 'pm_rate', 'pm_tax', 'pm_service',
            'pm_coupon', 'pm_activity', 'pm_activity_session', 'pm_booking', 'pm_article', 'pm_page', 'pm_comment', 'pm_slide', 'pm_media'] as $table) {
            if ($this->source->hasTable($table)) {
                $multilingual = $this->source->hasColumn($table, 'lang');
                $counts[$table] = $multilingual
                    ? (int) $this->source->db()->query('SELECT COUNT(DISTINCT id) FROM `' . $table . '`')->fetchColumn()
                    : $this->source->count($table);
            }
        }

        return $counts;
    }

    // Steps.

    /**
     * Checks that this site is new, then removes its demo catalogue.
     */
    private function stepPrepare(): array
    {
        $db = $this->writer->db();
        $problem = $this->targetProblem();
        if ($problem !== null) {
            throw new RuntimeException($problem);
        }
        $cleared = 0;
        if ((int) $db->query("SELECT COUNT(*) FROM pm_import_map WHERE source = 'pm_hotel'")->fetchColumn() === 0) {
            foreach (self::DEMO_TABLES as $table) {
                $cleared += $this->writer->clear($table);
            }
            foreach (self::DEMO_MEDIA as $module) {
                $this->writer->clearMedia($module);
            }
        }

        return ['demo_rows_removed' => $cleared];
    }

    /**
     * Languages of the old site, found here by their tag or created.
     */
    private function stepLanguages(): array
    {
        $created = 0;
        $legacyMain = null;
        foreach ($this->source->languages() as $legacyId => $language) {
            if ($this->langByTag($language['tag']) === null) {
                $id = $this->writer->nextId('pm_lang');
                $this->writer->insert('pm_lang', [
                    'id' => $id, 'title' => $language['title'], 'tag' => $language['tag'], 'locale' => self::locale($language['tag']),
                    'main' => 0, 'checked' => $language['checked'] ? 1 : 0, 'rank' => $id, 'rtl' => in_array($language['tag'], ['ar', 'he', 'fa', 'ur'], true) ? 1 : 0
                ]);
                $created++;
            }
            if ($language['main']) {
                $legacyMain = $language['tag'];
            }
        }
        // The main language of the old site stays the main one.
        if ($legacyMain !== null && ($id = $this->langByTag($legacyMain)) !== null && !$this->writer->isDryRun()) {
            $this->writer->db()->exec('UPDATE pm_lang SET main = 0');
            $this->writer->db()->prepare('UPDATE pm_lang SET main = 1 WHERE id = :id')->execute([':id' => $id]);
        }
        $this->loadLanguages();
        // A language this site did not have gets its pages, menus and texts, from the main language.
        $completed = $created > 0 ? $this->completeLanguages() : 0;

        return ['languages' => count($this->languages), 'languages_created' => $created, 'rows_translated' => $completed];
    }

    /**
     * Accounts: the installer of this site keeps his account; the others keep their id when it is free.
     * Passwords stay unsalted MD5 wrapped in password_hash() until the first login.
     */
    private function stepUsers(): array
    {
        $db = $this->writer->db();
        $find = $db->prepare('SELECT id FROM pm_user WHERE login = :login OR email = :email LIMIT 1');
        $counts = ['users' => 0, 'users_merged' => 0, 'customers' => 0];
        foreach ($this->source->rows('pm_user') as $row) {
            $legacyId = (int) $row['id'];
            if ($this->writer->mapped('pm_user', $legacyId) !== null) {
                continue;
            }
            // Hashing the passwords is what takes time: by batches.
            if ($this->pause($counts['users'])) {
                break;
            }
            $find->execute([':login' => (string) $row['login'], ':email' => (string) $row['email']]);
            $existing = $find->fetchColumn();
            if ($existing !== false) {
                // The installer of this site, or an account of the old site with the same login or e-mail.
                $this->writer->remember('pm_user', $legacyId, (int) $existing);
                $this->writer->note('users', 'user_merged', ['user' => $legacyId, 'into' => (int) $existing]);
                $counts['users_merged']++;
                continue;
            }
            $id = $this->writer->exists('pm_user', $legacyId) ? $this->writer->nextId('pm_user') : $legacyId;
            $pass = AuthUtils::wrapLegacyMd5((string) $row['pass']);
            if ($pass === null) {
                // Not an MD5 hash: the account needs a new password (forgotten password link).
                $pass = '';
                $this->writer->note('users', 'password_reset', ['user' => $legacyId]);
            }
            $type = in_array((string) $row['type'], ['administrator', 'manager', 'editor', 'registered', 'hotel'], true) ? (string) $row['type'] : 'registered';
            $this->writer->insert('pm_user', [
                'id' => $id, 'firstname' => $row['firstname'] ?? '', 'lastname' => $row['lastname'] ?? '', 'email' => $row['email'] ?? '',
                'login' => $row['login'] ?? '', 'pass' => $pass, 'type' => $type, 'company' => $row['company'] ?? '',
                'add_date' => $row['add_date'] ?? time(), 'edit_date' => $row['edit_date'] ?? null, 'checked' => (int) ($row['checked'] ?? 1)
            ]);
            $this->writer->remember('pm_user', $legacyId, $id);
            $counts['users']++;
            $customer = [
                'id_user' => $id, 'phone' => trim((string) (($row['phone'] ?? '') ?: ($row['mobile'] ?? ''))), 'address' => (string) ($row['address'] ?? ''),
                'postcode' => (string) ($row['postcode'] ?? ''), 'city' => (string) ($row['city'] ?? ''), 'country' => (string) ($row['country'] ?? ''), 'edit_date' => time()
            ];
            if ($customer['phone'] . $customer['address'] . $customer['postcode'] . $customer['city'] . $customer['country'] !== '' && $this->writer->hasTable('pm_customer')) {
                $this->writer->insert('pm_customer', $customer);
                $counts['customers']++;
            }
        }

        return $counts;
    }

    /**
     * Destinations, facilities, themes of the hotels, hotels and rooms, with their files.
     */
    private function stepCatalogue(): array
    {
        $counts = [];
        $counts['destinations'] = $this->copyItems('pm_destination', 'pm_destination', static function (array $row): array {
            return $row;
        });
        $counts['facilities'] = $this->copyItems('pm_facility', 'pm_facility', function (array $row) {
            $row['checked'] = 1;
            $row['icon'] = $this->facilityIcon((int) $row['id']);
            return $row;
        }, false);
        $counts['hotels'] = $this->source->hasTable('pm_hotel') ? $this->copyItems('pm_hotel', 'pm_hotel', function (array $row): array {
            $row['users'] = implode(',', $this->writer->mappedList('pm_user', $row['users'] ?? ''));
            unset($row['paypal_email']);
            return $row;
        }) : $this->createProperty();
        // The rooms of a site of one hotel have no hotel: they belong to its property.
        $property = $this->writer->mapped('pm_hotel', 0);
        $locks = [];
        $counts['rooms'] = $this->copyItems('pm_room', 'pm_room', function (array $row) use (&$locks, $property): array {
            $row['id_hotel'] = $row['id_hotel'] ?? $property;
            $row['users'] = implode(',', $this->writer->mappedList('pm_user', $row['users'] ?? ''));
            if (!empty($row['start_lock']) && !empty($row['end_lock'])) {
                $locks[(int) $row['id']] = [(int) $row['id_hotel'], (int) $row['start_lock'], (int) $row['end_lock']];
            }
            return $row;
        });
        foreach ($counts as $kind => $count) {
            if ($count === 0) {
                unset($counts[$kind]);
            }
        }
        $counts['closings'] = 0;
        foreach ($locks as $room => [$hotel, $start, $end]) {
            if ($this->writer->mapped('pm_room_lock', $room) === null) {
                $this->writer->remember('pm_room_lock', $room, $this->insertClosing($room, $hotel, $start, $end, null, 'room_lock'));
                $counts['closings']++;
            }
        }
        foreach ($this->source->rows('pm_room_closing') as $row) {
            if ($this->writer->mapped('pm_room_closing', (int) $row['id']) !== null) {
                continue;
            }
            $room = $this->writer->mapped('pm_room', (int) $row['id_room']);
            if ($room === null) {
                continue;
            }
            $id = $this->insertClosing($room, $this->roomHotel($room), (int) $row['from_date'], (int) $row['to_date'], (int) ($row['stock'] ?? 0), null);
            $this->writer->remember('pm_room_closing', (int) $row['id'], $id);
            $counts['closings']++;
        }
        $counts['calendars'] = $this->importCalendars();

        return $counts;
    }

    /**
     * Taxes, then the rates of every room converted by LegacyRates.
     */
    private function stepRates(): array
    {
        $counts = ['taxes' => $this->importTaxes(), 'rates' => 0, 'plans' => 0, 'restrictions' => 0, 'supplements' => 0];
        $packages = $this->packages();
        $children = [];
        foreach ($this->source->rows('pm_rate_child') as $row) {
            $children[(int) $row['id_rate']][] = ['min' => (int) $row['min_age'], 'max' => (int) $row['max_age'], 'price' => (float) $row['price']];
        }
        $byRoom = [];
        foreach ($this->source->rows('pm_rate') as $row) {
            $package = (int) ($row['id_package'] ?? 0);
            if ($package === 0 && isset($row['type'])) {
                // Before 4.4.0: the package is the type of the rate.
                $package = -(array_search((string) $row['type'], array_keys(LegacyValues::packagesBefore440()), true) + 1);
            }
            $byRoom[(int) $row['id_room']][] = [
                'id' => (int) $row['id'], 'package' => $package, 'start' => (string) LegacyValues::date($row['start_date']), 'end' => (string) LegacyValues::date($row['end_date']),
                'price' => (float) $row['price'], 'people' => (int) ($row['people'] ?? 0), 'price_sup' => (float) ($row['price_sup'] ?? 0),
                'child_price' => (float) ($row['child_price'] ?? 0), 'children' => $children[(int) $row['id']] ?? [], 'discount' => (float) ($row['discount'] ?? 0),
                'discount_type' => (string) ($row['discount_type'] ?? 'rate'), 'fixed_sup' => (float) ($row['fixed_sup'] ?? 0),
                'min_stay' => isset($row['min_stay']) ? (int) $row['min_stay'] : null, 'vat' => $this->vatOf($row)
            ];
        }
        $plans = [];
        foreach ($byRoom as $legacyRoom => $rates) {
            $room = $this->writer->mapped('pm_room', $legacyRoom);
            if ($room === null) {
                $this->writer->note('rates', 'rates_without_room', ['room' => $legacyRoom]);
                continue;
            }
            if ($this->alreadyPriced($room)) {
                continue;
            }
            $hotel = $this->roomHotel($room);
            $converted = LegacyRates::convert($packages, $rates);
            foreach ($converted['notes'] as $note) {
                $this->writer->note('rates', $note['code'], ['room' => $room] + $note);
            }
            foreach ($converted['rates'] as $rate) {
                $row = ['id_hotel' => $hotel, 'id_room' => $room, 'start_date' => self::timestamp($rate['start']), 'end_date' => self::timestamp($rate['end']),
                    'price' => self::amount($rate['price']), 'people' => $rate['people'], 'price_extra_adult' => self::amount($rate['extra_adult']),
                    'price_extra_child' => $rate['extra_child'] !== null ? self::amount($rate['extra_child']) : null, 'checked' => 1,
                    'child_prices' => $rate['children'] !== null ? json_encode(array_map(static function (array $bracket) {
                        return ['min' => $bracket['min'], 'max' => $bracket['max'], 'price' => self::amount($bracket['price'])];
                    }, $rate['children'])) : null];
                for ($day = 1; $day <= 7; $day++) {
                    $row['price_' . $day] = isset($rate['weekdays'][$day]) ? self::amount($rate['weekdays'][$day]) : null;
                }
                $this->writer->insert('pm_rate', $row);
                $counts['rates']++;
            }
            foreach ($converted['plans'] as $plan) {
                $key = implode('|', [$hotel, $plan['title'], $plan['adjustment_type'], $plan['adjustment'], $plan['min_nights'], $plan['max_nights'], $plan['stay_from'], $plan['stay_until']]);
                $plans[$key] = ($plans[$key] ?? ['hotel' => $hotel, 'plan' => $plan, 'rooms' => []]);
                $plans[$key]['rooms'][] = $room;
            }
            foreach ($converted['restrictions'] as $restriction) {
                $this->writer->insert('pm_restriction', [
                    'id_hotel' => $hotel, 'rooms' => (string) $room, 'start_date' => self::timestamp($restriction['start']), 'end_date' => self::timestamp($restriction['end']),
                    'min_stay' => $restriction['min_stay'], 'max_stay' => $restriction['max_stay'],
                    'closed_arrival' => $restriction['closed_arrival'] !== null ? implode(',', $restriction['closed_arrival']) : null,
                    'closed_departure' => $restriction['closed_departure'] !== null ? implode(',', $restriction['closed_departure']) : null,
                    'stop_sell' => null, 'checked' => 1
                ]);
                $counts['restrictions']++;
            }
            foreach ($converted['supplements'] as $supplement) {
                $vat = 0.0;
                foreach ($rates as $rate) {
                    if ($rate['id'] === $supplement['rate']) {
                        $vat = $rate['vat'];
                    }
                }
                $this->insertService($hotel, [$room], $this->texts(['fr' => 'Supplément du séjour', 'en' => 'Stay supplement']), '',
                    $supplement['amount'], 'stay', 'room', $vat, true, 1, self::timestamp($supplement['start']), self::timestamp($supplement['end']));
                $counts['supplements']++;
            }
            $capacity = $converted['capacity'];
            if (($capacity['max_adults'] !== null || $capacity['max_people'] !== null) && !$this->writer->isDryRun()) {
                $this->writer->db()->prepare('UPDATE pm_room SET max_adults = LEAST(max_adults, :adults), max_people = LEAST(max_people, :people) WHERE id = :id')
                    ->execute([':adults' => $capacity['max_adults'] ?? 999, ':people' => $capacity['max_people'] ?? 999, ':id' => $room]);
                $this->writer->note('rates', 'capacity_limited', ['room' => $room] + $capacity);
            }
        }
        foreach ($plans as $group) {
            $plan = $group['plan'];
            $id = $this->writer->nextId('pm_rate_plan');
            foreach ($this->tags as $lang => $tag) {
                $this->writer->insert('pm_rate_plan', [
                    'id' => $id, 'lang' => $lang, 'id_hotel' => $group['hotel'], 'rooms' => implode(',', array_unique($group['rooms'])), 'title' => $plan['title'],
                    'descr' => '', 'adjustment_type' => $plan['adjustment_type'],
                    'adjustment' => $plan['adjustment_type'] === 'percent' ? $plan['adjustment'] : self::amount((int) $plan['adjustment']),
                    'meal_plan' => 'none', 'refundable' => '1', 'free_cancellation_days' => null,
                    'stay_from' => self::timestamp($plan['stay_from']), 'stay_until' => self::timestamp($plan['stay_until']),
                    'min_nights' => $plan['min_nights'], 'max_nights' => $plan['max_nights'], 'checked' => 1, 'rank' => $id
                ]);
            }
            $counts['plans']++;
        }

        return $counts;
    }

    /**
     * Services and coupons.
     */
    private function stepExtras(): array
    {
        $counts = ['services' => 0, 'coupons' => 0];
        $services = [];
        foreach ($this->source->rows('pm_service', 'id,lang') as $row) {
            $services[(int) $row['id']][(int) ($row['lang'] ?? 0)] = $row;
        }
        foreach ($services as $legacyId => $rows) {
            if ($this->writer->mapped('pm_service', $legacyId) !== null) {
                continue;
            }
            $first = reset($rows);
            $charge = LegacyValues::service((string) ($first['type'] ?? ''));
            if (!$charge['known']) {
                $this->writer->note('extras', 'service_type_unknown', ['service' => $legacyId, 'type' => (string) ($first['type'] ?? '')]);
            }
            $titles = [];
            $descriptions = [];
            foreach ($rows as $legacyLang => $row) {
                if (isset($this->languages[$legacyLang])) {
                    $titles[$this->languages[$legacyLang]] = (string) $row['title'];
                    $descriptions[$this->languages[$legacyLang]] = (string) ($row['descr'] ?? '');
                }
            }
            if (preg_match('/tourist|s[ée]jour|taxe/i', (string) $first['title']) && (int) ($first['mandatory'] ?? 0) === 1) {
                $this->writer->note('extras', 'service_tax', ['service' => $legacyId, 'title' => (string) $first['title']]);
            }
            // A service of the rooms of several hotels: one per hotel.
            $byHotel = [];
            foreach ($this->writer->mappedList('pm_room', $first['rooms'] ?? '') as $room) {
                $byHotel[$this->roomHotel($room)][] = $room;
            }
            foreach ($byHotel as $hotel => $rooms) {
                $id = $this->insertService($hotel, $rooms, $titles, $descriptions, LegacyRates::cents($first['price'] ?? 0), $charge['basis'], $charge['target'],
                    $this->vatOf($first), (int) ($first['mandatory'] ?? 0) === 1, $charge['max_quantity'],
                    !empty($first['start_date']) ? (int) $first['start_date'] : null, !empty($first['end_date']) ? (int) $first['end_date'] : null,
                    (int) ($first['checked'] ?? 1));
                $this->writer->remember('pm_service', $legacyId * 1000 + $hotel, $id);
                if ($this->writer->mapped('pm_service', $legacyId) === null) {
                    $this->writer->remember('pm_service', $legacyId, $id);
                }
                $counts['services']++;
            }
        }
        foreach ($this->source->rows('pm_coupon') as $row) {
            $legacyId = (int) $row['id'];
            if ($this->writer->mapped('pm_coupon', $legacyId) !== null) {
                continue;
            }
            $rooms = $this->writer->mappedList('pm_room', $row['rooms'] ?? '');
            $hotels = array_values(array_unique(array_map([$this, 'roomHotel'], $rooms)));
            $discount = (float) ($row['discount'] ?? $row['value'] ?? 0);
            $type = LegacyValues::couponDiscount($row['discount_type'] ?? 'rate');
            $id = $this->writer->insert('pm_coupon', [
                'id' => $this->writer->exists('pm_coupon', $legacyId) ? null : $legacyId, 'title' => (string) ($row['title'] ?? $row['code']), 'code' => (string) $row['code'],
                'id_hotel' => count($hotels) === 1 ? $hotels[0] : null, 'rooms' => implode(',', $rooms), 'discount_type' => $type,
                'value' => $type === 'percent' ? $discount : number_format($discount, 2, '.', ''),
                'valid_from' => !empty($row['publish_date']) ? (int) $row['publish_date'] : null, 'valid_until' => !empty($row['unpublish_date']) ? (int) $row['unpublish_date'] : null,
                'once_per_guest' => (int) ($row['once'] ?? 0) === 1 ? '1' : '', 'checked' => (int) ($row['checked'] ?? 1)
            ]);
            $this->writer->remember('pm_coupon', $legacyId, $id ?: $legacyId);
            $counts['coupons']++;
        }

        return $counts;
    }

    /**
     * Activities and their sessions.
     */
    private function stepActivities(): array
    {
        $table = $this->source->hasColumn('pm_activity', 'duration') ? 'pm_activity' : null;
        if ($table === null) {
            return ['activities' => 0, 'sessions' => 0];
        }
        $counts = ['activities' => $this->copyItems('pm_activity', 'pm_hotel_activity', function (array $row): array {
            $row['hotels'] = implode(',', $this->writer->mappedList('pm_hotel', $row['hotels'] ?? ''));
            $row['stay_only'] = '';
            return $row;
        }, true, 'activity', 'hotel_activity'), 'sessions' => 0];
        $hours = [];
        foreach ($this->source->rows('pm_activity_session_hour', 'id_activity_session,start_h,start_m') as $row) {
            $hours[(int) $row['id_activity_session']][] = sprintf('%02d:%02d', (int) $row['start_h'], (int) $row['start_m']);
        }
        $maxPeople = [];
        foreach ($this->source->rows('pm_activity', 'id,lang') as $row) {
            $maxPeople[(int) $row['id']] = (int) ($row['max_people'] ?? 0);
        }
        foreach ($this->source->rows('pm_activity_session') as $row) {
            $legacyId = (int) $row['id'];
            $activity = $this->writer->mapped('pm_activity', (int) $row['id_activity']);
            if ($activity === null || $this->writer->mapped('pm_activity_session', $legacyId) !== null) {
                continue;
            }
            $discounted = static function ($price) use ($row): int {
                $cents = LegacyRates::cents($price);
                $discount = (float) ($row['discount'] ?? 0);
                if ($discount <= 0) {
                    return $cents;
                }
                return ($row['discount_type'] ?? 'rate') === 'fixed' ? max(0, $cents - LegacyRates::cents($discount)) : (int) round($cents * (1 - min(100, $discount) / 100));
            };
            $id = $this->writer->insert('pm_hotel_activity_session', [
                'id_activity' => $activity, 'start_date' => (int) $row['start_date'], 'end_date' => (int) $row['end_date'], 'days' => (string) ($row['days'] ?? ''),
                'times' => implode(',', $hours[$legacyId] ?? []), 'price' => self::amount($discounted($row['price'] ?? 0)),
                'price_child' => self::amount($discounted($row['price_child'] ?? 0)), 'max_people' => $maxPeople[(int) $row['id_activity']] ?? null, 'checked' => 1
            ]);
            $this->writer->remember('pm_activity_session', $legacyId, $id);
            $counts['sessions']++;
            if (empty($hours[$legacyId])) {
                $this->writer->note('activities', 'session_without_hour', ['session' => $legacyId]);
            }
        }

        return $counts;
    }

    /**
     * Bookings with their rooms, services, activities, taxes and payments, as
     * they were invoiced: an imported booking is never priced again.
     */
    private function stepBookings(): array
    {
        $counts = ['bookings' => 0, 'rooms' => 0, 'services' => 0, 'activities' => 0, 'taxes' => 0, 'payments' => 0, 'to_place' => 0];
        $currency = '';
        if ($this->source->hasColumn('pm_currency', 'code')) {
            foreach ($this->source->rows('pm_currency') as $row) {
                if ((int) ($row['main'] ?? 0) === 1) {
                    $currency = strtoupper(substr((string) $row['code'], 0, 3));
                }
            }
        }
        $lines = [];
        foreach (['pm_booking_room', 'pm_booking_service', 'pm_booking_activity', 'pm_booking_tax', 'pm_booking_payment'] as $table) {
            foreach ($this->source->rows($table) as $row) {
                $lines[$table][(int) $row['id_booking']][] = $row;
            }
        }
        $coupons = [];
        foreach ($this->source->rows('pm_coupon') as $row) {
            $coupons[(int) $row['id']] = (string) $row['code'];
        }
        $taxTypes = [];
        foreach ($this->writer->db()->query('SELECT DISTINCT id, type FROM pm_tax')->fetchAll(PDO::FETCH_NUM) as [$id, $type]) {
            $taxTypes[(int) $id] = (string) $type;
        }
        $today = Stay::today();
        // Rooms given to the stays to come by a previous batch.
        $placed = [];
        $statement = $this->writer->db()->prepare("SELECT br.id_room, br.unit, b.arrival, b.departure FROM pm_booking_room br
            INNER JOIN pm_booking b ON b.id = br.id_booking WHERE br.unit IS NOT NULL AND b.status <> 'cancelled' AND b.departure > :today");
        $statement->execute([':today' => self::timestamp($today)]);
        foreach ($statement->fetchAll(PDO::FETCH_NUM) as [$room, $unit, $from, $to]) {
            $placed[(int) $room][(int) $unit][] = [gmdate('Y-m-d', (int) $from), gmdate('Y-m-d', (int) $to)];
        }
        $stock = [];
        foreach ($this->writer->db()->query('SELECT DISTINCT id, stock FROM pm_room')->fetchAll(PDO::FETCH_NUM) as [$id, $units]) {
            $stock[(int) $id] = max(1, (int) $units);
        }
        $references = array_flip($this->writer->db()->query('SELECT reference FROM pm_booking')->fetchAll(PDO::FETCH_COLUMN));
        foreach ($this->source->rows('pm_booking', 'from_date,id') as $row) {
            $legacyId = (int) $row['id'];
            if ($this->writer->mapped('pm_booking', $legacyId) !== null || $this->writer->mapped('pm_booking_skipped', $legacyId) !== null) {
                continue;
            }
            if ($this->pause($counts['bookings'])) {
                break;
            }
            $hotel = $this->writer->mapped('pm_hotel', (int) ($row['id_hotel'] ?? 0));
            $arrival = LegacyValues::date($row['from_date'] ?? null);
            $departure = LegacyValues::date($row['to_date'] ?? null);
            $rooms = $lines['pm_booking_room'][$legacyId] ?? [];
            if ($rooms === [] && !empty($row['id_room'])) {
                // Before 6.0.0, a booking had one room.
                $rooms = [['id_room' => $row['id_room'], 'title' => $row['room'] ?? '', 'adults' => $row['adults'] ?? 0, 'children' => $row['children'] ?? 0, 'amount' => $row['amount'] ?? 0]];
            }
            $services = $lines['pm_booking_service'][$legacyId] ?? [];
            $activities = $lines['pm_booking_activity'][$legacyId] ?? [];
            if ($rooms === [] && $activities !== []) {
                // Activities booked alone had neither hotel nor dates: those of their activities, as here.
                $dates = array_filter(array_map(static function (array $line) {
                    return LegacyValues::date($line['date'] ?? null);
                }, $activities));
                $arrival = $dates !== [] ? min($dates) : null;
                $departure = $dates !== [] ? max($dates) : null;
                foreach ($activities as $line) {
                    $activityHotels = $hotel === null ? $this->activityHotels((int) ($line['id_activity'] ?? 0)) : [];
                    $hotel = $hotel ?? ($activityHotels[0] ?? null);
                }
            } elseif ($rooms === []) {
                // A cart the legacy saved and nobody booked.
                $this->writer->note('bookings', 'booking_empty', ['booking' => $legacyId]);
                $this->writer->remember('pm_booking_skipped', $legacyId, 0);
                continue;
            }
            if ($hotel === null || $arrival === null || $departure === null || ($rooms !== [] && $departure <= $arrival)) {
                $this->writer->note('bookings', 'booking_skipped', ['booking' => $legacyId]);
                $this->writer->remember('pm_booking_skipped', $legacyId, 0);
                continue;
            }
            $status = LegacyValues::bookingStatus($row['status'] ?? 1);
            $sum = static function (array $rows): float {
                return array_sum(array_map(static function (array $line) {
                    return (float) ($line['amount'] ?? 0);
                }, $rows));
            };
            do {
                $reference = BookingRepository::newReference();
            } while (isset($references[$reference]));
            $references[$reference] = true;
            $notes = ['Imported from the previous site (booking #' . $legacyId . ').'];
            if ($status['note'] === 'payment_refused') {
                $notes[] = 'Payment refused.';
            }
            if (trim((string) ($row['trans'] ?? '')) !== '') {
                $notes[] = 'Transaction: ' . trim((string) $row['trans']);
            }
            $method = LegacyValues::paymentMethod($row['payment_option'] ?? $row['payment_method'] ?? null);
            $id = $this->writer->exists('pm_booking', $legacyId) ? $this->writer->nextId('pm_booking') : $legacyId;
            $couponId = !empty($row['id_coupon']) ? $this->writer->mapped('pm_coupon', (int) $row['id_coupon']) : null;
            $this->writer->insert('pm_booking', [
                'id' => $id, 'reference' => $reference, 'token' => bin2hex(random_bytes(16)), 'id_hotel' => $hotel,
                'id_user' => !empty($row['id_user']) ? $this->writer->mapped('pm_user', (int) $row['id_user']) : null,
                'users' => implode(',', $this->writer->mappedList('pm_user', $row['users'] ?? '')), 'lang' => $this->mainLang, 'status' => $status['status'],
                'source' => 'website', 'arrival' => self::timestamp($arrival), 'departure' => self::timestamp($departure),
                'nights' => Stay::daysBetween($arrival, $departure), 'adults' => (int) ($row['adults'] ?? 0), 'children' => (int) ($row['children'] ?? 0),
                'currency' => $currency, 'room_amount' => self::money($row['amount'] ?? 0), 'vat_amount' => self::money($row['tax_amount'] ?? 0),
                'fees_amount' => self::money($row['tourist_tax'] ?? 0), 'extras_amount' => self::money($sum($services)),
                'activities_amount' => self::money($sum($activities)), 'id_coupon' => $couponId,
                'coupon_code' => !empty($row['id_coupon']) ? ($coupons[(int) $row['id_coupon']] ?? '') : '', 'discount_amount' => self::money($row['discount'] ?? 0),
                'total' => self::money($row['total'] ?? 0), 'paid' => self::money($row['paid'] ?? 0), 'due_now' => self::money($row['down_payment'] ?? 0),
                'payment_method' => $method, 'firstname' => (string) ($row['firstname'] ?? ''), 'lastname' => (string) ($row['lastname'] ?? ''),
                'email' => (string) ($row['email'] ?? ''), 'phone' => trim((string) (($row['phone'] ?? '') ?: ($row['mobile'] ?? ''))),
                'company' => (string) ($row['company'] ?? ''), 'address' => (string) ($row['address'] ?? ''), 'postcode' => (string) ($row['postcode'] ?? ''),
                'city' => (string) ($row['city'] ?? ''), 'country' => (string) ($row['country'] ?? ''), 'comments' => (string) ($row['comments'] ?? ''),
                'notes' => implode("\n", $notes), 'add_date' => (int) ($row['add_date'] ?? time()), 'edit_date' => !empty($row['edit_date']) ? (int) $row['edit_date'] : null,
                'cancel_date' => $status['status'] === 'cancelled' ? (int) (($row['edit_date'] ?? 0) ?: ($row['add_date'] ?? time())) : null
            ]);
            $this->writer->remember('pm_booking', $legacyId, $id);
            $counts['bookings']++;

            $future = $status['status'] !== 'cancelled' && $departure > $today;
            foreach ($rooms as $room) {
                $roomId = $this->writer->mapped('pm_room', (int) $room['id_room']);
                if ($roomId === null) {
                    $this->writer->note('bookings', 'booking_room_missing', ['booking' => $legacyId, 'room' => (int) $room['id_room']]);
                    continue;
                }
                $unit = null;
                if ($future) {
                    // The legacy had no room numbers: a stay to come takes the first room free.
                    for ($candidate = 1; $candidate <= ($stock[$roomId] ?? 1) && $unit === null; $candidate++) {
                        $free = true;
                        foreach ($placed[$roomId][$candidate] ?? [] as [$from, $to]) {
                            if ($arrival < $to && $from < $departure) {
                                $free = false;
                                break;
                            }
                        }
                        $unit = $free ? $candidate : null;
                    }
                    if ($unit !== null) {
                        $placed[$roomId][$unit][] = [$arrival, $departure];
                    } else {
                        $counts['to_place']++;
                    }
                }
                $this->writer->insert('pm_booking_room', [
                    'id_booking' => $id, 'id_room' => $roomId, 'unit' => $unit, 'room_title' => (string) ($room['title'] ?? ''), 'id_rate_plan' => 0,
                    'rate_plan_title' => '', 'meal_plan' => 'none', 'refundable' => 1, 'adults' => (int) ($room['adults'] ?? 0),
                    'children_ages' => '', 'nights' => null, 'amount' => self::money($room['amount'] ?? 0), 'total' => self::money($room['amount'] ?? 0)
                ]);
                $counts['rooms']++;
            }
            foreach ($services as $service) {
                $serviceId = $this->writer->mapped('pm_service', (int) ($service['id_service'] ?? 0) * 1000 + $hotel)
                    ?? $this->writer->mapped('pm_service', (int) ($service['id_service'] ?? 0));
                $this->writer->insert('pm_booking_service', [
                    'id_booking' => $id, 'id_service' => $serviceId ?? 0, 'title' => (string) ($service['title'] ?? ''), 'quantity' => max(1, (int) ($service['qty'] ?? 1)),
                    'mandatory' => 0, 'amount' => self::money($service['amount'] ?? 0), 'vat_amount' => self::money(self::vatPart($service))
                ]);
                $counts['services']++;
            }
            foreach ($activities as $activity) {
                $this->writer->insert('pm_booking_activity', [
                    'id_booking' => $id, 'id_activity' => $this->writer->mapped('pm_activity', (int) ($activity['id_activity'] ?? 0)) ?? 0,
                    'title' => (string) ($activity['title'] ?? ''), 'date' => (int) (($activity['date'] ?? 0) ?: $row['from_date']), 'time' => null,
                    'adults' => (int) ($activity['adults'] ?? 0), 'children' => (int) ($activity['children'] ?? 0),
                    'amount' => self::money($activity['amount'] ?? 0), 'vat_amount' => self::money(self::vatPart($activity))
                ]);
                $counts['activities']++;
            }
            foreach ($lines['pm_booking_tax'][$legacyId] ?? [] as $tax) {
                $taxId = !empty($tax['id_tax']) ? $this->writer->mapped('pm_tax', (int) $tax['id_tax']) : null;
                $type = $taxId !== null ? ($taxTypes[$taxId] ?? 'vat') : 'vat';
                $this->writer->insert('pm_booking_tax', [
                    'id_booking' => $id, 'id_tax' => $taxId, 'name' => (string) ($tax['name'] ?? ''), 'type' => $type, 'included' => $type === 'vat' ? 1 : 0,
                    'amount' => self::money($tax['amount'] ?? 0)
                ]);
                $counts['taxes']++;
            }
            foreach ($lines['pm_booking_payment'][$legacyId] ?? [] as $payment) {
                $date = (int) (($payment['date'] ?? 0) ?: ($row['payment_date'] ?? 0) ?: ($row['add_date'] ?? time()));
                $this->writer->insert('pm_booking_payment', [
                    'id_booking' => $id, 'method' => LegacyValues::paymentMethod($payment['method'] ?? null), 'status' => 'paid',
                    'amount' => self::money($payment['amount'] ?? 0), 'currency' => $currency, 'transaction_ref' => (string) ($payment['trans'] ?? ''),
                    'note' => (string) ($payment['descr'] ?? ''), 'add_date' => $date, 'paid_date' => $date
                ]);
                $counts['payments']++;
            }
        }
        if ($counts['to_place'] > 0) {
            $this->writer->note('bookings', 'bookings_to_place', ['count' => $counts['to_place']]);
        }

        return $counts;
    }

    /**
     * Pages, menus, widgets, articles, tags, comments, slides, media library,
     * popups, messages, locations, currencies and social links. A table of
     * this site is replaced only when the old site has content for it. The
     * system pages of the old site give their texts and addresses to those of
     * this site; its own pages are created.
     */
    private function stepContent(): array
    {
        $counts = ['pages' => 0, 'pages_updated' => 0];
        $this->importPages($counts);
        if ($this->writer->mapped('content', 1) === null) {
            // Demo content of this site replaced by that of the old site, when it has some.
            foreach (['pm_tag' => null, 'pm_article' => 'article', 'pm_slide' => 'slide', 'pm_popup' => null, 'pm_location' => null,
                'pm_currency' => null, 'pm_social' => null] as $table => $media) {
                if ($this->source->count($table) === 0) {
                    continue;
                }
                $this->writer->clear($table);
                $this->writer->clear($table . '_file');
                if ($media !== null) {
                    $this->writer->clearMedia($media);
                }
            }
            if ($this->source->count('pm_article') > 0 && !$this->writer->isDryRun()) {
                $this->writer->db()->exec("DELETE FROM pm_comment WHERE item_type = 'article'");
            }
        }
        $counts['tags'] = $this->copyItems('pm_tag', 'pm_tag', function (array $row): array {
            // The icons of the tags are gone: the themes of the hotels have none.
            unset($row['icon']);
            $row['pages'] = implode(',', $this->writer->mappedList('pm_page', $row['pages'] ?? ''));
            return $row;
        }, false);
        $counts['articles'] = $this->copyItems('pm_article', 'pm_article', function (array $row): array {
            $row['id_page'] = $this->writer->mapped('pm_page', (int) ($row['id_page'] ?? 0));
            $row['users'] = implode(',', $this->writer->mappedList('pm_user', $row['users'] ?? ''));
            $row['show_langs'] = $this->langList($row['show_langs'] ?? '');
            $row['hide_langs'] = $this->langList($row['hide_langs'] ?? '');
            return $row;
        });
        $counts['slides'] = $this->copyItems('pm_slide', 'pm_slide', function (array $row): array {
            $row['id_page'] = $this->writer->mapped('pm_page', (int) ($row['id_page'] ?? 0));
            return $row;
        });
        $counts['popups'] = $this->copyItems('pm_popup', 'pm_popup', function (array $row): array {
            $row['pages'] = implode(',', $this->writer->mappedList('pm_page', $row['pages'] ?? ''));
            return $row;
        }, false);
        foreach (['pm_location' => 'locations', 'pm_currency' => 'currencies', 'pm_social' => 'social_links', 'pm_message' => 'messages'] as $table => $kind) {
            $counts[$kind] = 0;
            foreach ($this->source->rows($table) as $row) {
                if ($this->writer->mapped($table, (int) $row['id']) !== null) {
                    continue;
                }
                if (isset($row['pages'])) {
                    $row['pages'] = implode(',', $this->writer->mappedList('pm_page', $row['pages']));
                }
                // Locations had tags (surroundings page), which this site does not have.
                unset($row['tags']);
                $id = $this->writer->exists($table, (int) $row['id']) ? $this->writer->nextId($table) : (int) $row['id'];
                $this->writer->insert($table, ['id' => $id] + $row);
                $this->writer->remember($table, (int) $row['id'], $id);
                $counts[$kind]++;
            }
        }
        $counts['menu_items'] = $this->importMenu();
        $counts += $this->importWidgets();
        $counts['media'] = $this->importMediaLibrary();
        $counts['comments'] = $this->importComments();
        $this->writer->remember('content', 1, 1);

        return array_filter($counts);
    }

    /**
     * Pages: those of a model this site has give it their texts; the others
     * (the client's own pages) are created, or update the page of the same address.
     */
    private function importPages(array &$counts): void
    {
        $db = $this->writer->db();
        $pages = [];
        foreach ($this->source->rows('pm_page', 'id,lang') as $row) {
            $pages[(int) $row['id']][(int) $row['lang']] = $row;
        }
        $byModel = [];
        foreach ($db->query('SELECT DISTINCT id, page_model FROM pm_page ORDER BY id')->fetchAll(PDO::FETCH_NUM) as [$id, $model]) {
            $byModel[(string) $model] = $byModel[(string) $model] ?? (int) $id;
        }
        foreach ($pages as $legacyId => $rows) {
            if ($this->writer->mapped('pm_page', $legacyId) !== null) {
                continue;
            }
            $first = $this->mainRow($rows);
            $model = (string) ($first['page_model'] ?? 'page');
            if (array_key_exists($model, self::PAGE_MODELS)) {
                $target = self::PAGE_MODELS[$model] !== null ? ($byModel[self::PAGE_MODELS[$model]] ?? null) : null;
                if ($target === null) {
                    $this->writer->note('content', 'page_dropped', ['page' => $legacyId, 'model' => $model, 'title' => (string) $first['title']]);
                    continue;
                }
                $this->writer->remember('pm_page', $legacyId, $target);
                if (in_array($model, self::PAGE_TEXTS, true)) {
                    $this->updatePage($target, $rows, true);
                    $counts['pages_updated']++;
                }
                continue;
            }
            // A page of the client: model "page", or a model of the legacy theme this site does not have.
            if ($model !== 'page') {
                $this->writer->note('content', 'page_model_replaced', ['page' => $legacyId, 'model' => $model, 'title' => (string) $first['title']]);
            }
            $same = $this->contentPageByAlias($rows);
            if ($same !== null) {
                $this->updatePage($same, $rows, false);
                $this->writer->remember('pm_page', $legacyId, $same);
                $counts['pages_updated']++;
                continue;
            }
            $id = $this->writer->nextId('pm_page');
            $articleModel = (string) ($first['article_model'] ?? '');
            if ($articleModel !== '' && !in_array($articleModel, self::ARTICLE_MODELS, true)) {
                $articleModel = 'article';
            }
            foreach ($rows as $legacyLang => $row) {
                if (!isset($this->languages[$legacyLang])) {
                    continue;
                }
                $lang = $this->languages[$legacyLang];
                $alias = (string) ($row['alias'] ?? '');
                $this->writer->insert('pm_page', [
                    'id' => $id, 'lang' => $lang, 'page_model' => 'page', 'article_model' => $articleModel, 'text' => self::pageText($row),
                    'alias' => $alias !== '' && $this->aliasTaken($alias, $lang, $id) ? $alias . '-' . $id : $alias, 'id_parent' => null, 'system' => 0,
                    'show_langs' => $this->langList($row['show_langs'] ?? ''), 'hide_langs' => $this->langList($row['hide_langs'] ?? '')
                ] + $row);
            }
            $this->writer->remember('pm_page', $legacyId, $id);
            $this->writer->remember('pm_page_created', $legacyId, $id);
            $counts['pages']++;
        }
        // Parents of the pages created, once they all exist.
        $parent = $db->prepare('UPDATE pm_page SET id_parent = :parent WHERE id = :id');
        foreach ($pages as $legacyId => $rows) {
            $id = $this->writer->mapped('pm_page_created', $legacyId);
            $legacyParent = (int) (reset($rows)['id_parent'] ?? 0);
            if ($id !== null && $legacyParent > 0 && ($newParent = $this->writer->mapped('pm_page', $legacyParent)) !== null && !$this->writer->isDryRun()) {
                $parent->execute([':parent' => $newParent, ':id' => $id]);
            }
        }
    }

    /**
     * Gives the texts of a legacy page (one row per legacy language) to a page
     * of this site: the fields the old site filled in, and its address when it is free.
     */
    private function updatePage(int $id, array $rows, bool $system): void
    {
        foreach ($rows as $legacyLang => $row) {
            if (!isset($this->languages[$legacyLang])) {
                continue;
            }
            $lang = $this->languages[$legacyLang];
            $values = [];
            foreach (['title', 'subtitle', 'title_tag', 'descr', 'keywords'] as $field) {
                if (trim((string) ($row[$field] ?? '')) !== '') {
                    $values[$field] = (string) $row[$field];
                }
            }
            $text = self::pageText($row);
            if (trim(strip_tags($text)) !== '' || !$system) {
                $values['text'] = $text;
            }
            $alias = (string) ($row['alias'] ?? '');
            if ($alias !== '' && !$this->aliasTaken($alias, $lang, $id)) {
                // The address of the old site, which search engines know.
                $values['alias'] = $alias;
            }
            if ($values === [] || $this->writer->isDryRun()) {
                continue;
            }
            $set = [];
            $params = [':id' => $id, ':lang' => $lang];
            foreach ($values as $field => $value) {
                $set[] = '`' . $field . '` = :' . $field;
                $params[':' . $field] = $value;
            }
            $this->writer->db()->prepare('UPDATE pm_page SET ' . implode(', ', $set) . ' WHERE id = :id AND lang = :lang')->execute($params);
        }
    }

    /**
     * Row of an item in the main language of this site (legacy language id => row), else its first row.
     */
    private function mainRow(array $rows): array
    {
        $legacyMain = array_search($this->mainLang, $this->languages, true);

        return $legacyMain !== false && isset($rows[$legacyMain]) ? $rows[$legacyMain] : (reset($rows) ?: []);
    }

    /**
     * A list of legacy language ids, as ids of this site.
     */
    private function langList($list): string
    {
        $ids = [];
        foreach (LegacyValues::ids($list) as $legacyLang) {
            if (isset($this->languages[$legacyLang])) {
                $ids[] = $this->languages[$legacyLang];
            }
        }

        return implode(',', array_unique($ids));
    }

    /**
     * Content page of this site with the address of a legacy page in one of its languages.
     */
    private function contentPageByAlias(array $rows): ?int
    {
        $statement = $this->writer->db()->prepare("SELECT id FROM pm_page WHERE alias = :alias AND page_model = 'page' AND lang = :lang LIMIT 1");
        foreach ($rows as $legacyLang => $row) {
            $alias = (string) ($row['alias'] ?? '');
            if ($alias === '' || !isset($this->languages[$legacyLang])) {
                continue;
            }
            $statement->execute([':alias' => $alias, ':lang' => $this->languages[$legacyLang]]);
            $id = $statement->fetchColumn();
            if ($id !== false) {
                return (int) $id;
            }
        }

        return null;
    }

    private function aliasTaken(string $alias, int $lang, int $id): bool
    {
        $statement = $this->writer->db()->prepare('SELECT 1 FROM pm_page WHERE alias = :alias AND lang = :lang AND id <> :id LIMIT 1');
        $statement->execute([':alias' => $alias, ':lang' => $lang, ':id' => $id]);

        return $statement->fetchColumn() !== false;
    }

    /**
     * Text of a legacy page, its introduction (a field this version no longer has) first.
     */
    private static function pageText(array $row): string
    {
        $intro = trim((string) ($row['intro'] ?? ''));

        return ($intro !== '' ? '<p>' . $intro . '</p>' : '') . (string) ($row['text'] ?? '');
    }

    /**
     * Menu entries of the pages created, of the articles and of the other
     * addresses; this site already has an entry for each of its own pages.
     */
    private function importMenu(): int
    {
        $menu = [];
        foreach ($this->source->rows('pm_menu', 'id,lang') as $row) {
            $menu[(int) $row['id']][(int) $row['lang']] = $row;
        }
        $kept = [];
        foreach ($menu as $legacyId => $rows) {
            $row = reset($rows);
            $type = (string) ($row['item_type'] ?? '');
            if ($type === 'page') {
                $item = $this->writer->mapped('pm_page_created', (int) $row['id_item']);
                if ($item !== null) {
                    $kept[$legacyId] = $item;
                }
            } elseif ($type === 'article' && $this->writer->mapped('pm_article', (int) $row['id_item']) !== null) {
                $kept[$legacyId] = $this->writer->mapped('pm_article', (int) $row['id_item']);
            } elseif ($type === 'url') {
                $kept[$legacyId] = null;
            }
        }
        // An entry without a link (a heading of a submenu) only when one of its entries is kept.
        foreach ($menu as $legacyId => $rows) {
            if ((string) (reset($rows)['item_type'] ?? '') !== 'none') {
                continue;
            }
            foreach ($menu as $childId => $child) {
                if ((int) (reset($child)['id_parent'] ?? 0) === $legacyId && array_key_exists($childId, $kept)) {
                    $kept[$legacyId] = null;
                    break;
                }
            }
        }
        $count = 0;
        foreach ($kept as $legacyId => $item) {
            if ($this->writer->mapped('pm_menu', $legacyId) !== null) {
                continue;
            }
            $id = $this->writer->nextId('pm_menu');
            foreach ($menu[$legacyId] as $legacyLang => $row) {
                if (isset($this->languages[$legacyLang])) {
                    $this->writer->insert('pm_menu', ['id' => $id, 'lang' => $this->languages[$legacyLang], 'id_item' => $item, 'id_parent' => null,
                        'rank' => 100 + (int) ($row['rank'] ?? 0)] + $row);
                }
            }
            $this->writer->remember('pm_menu', $legacyId, $id);
            $count++;
        }
        $parent = $this->writer->db()->prepare('UPDATE pm_menu SET id_parent = :parent WHERE id = :id');
        foreach (array_keys($kept) as $legacyId) {
            $legacyParent = (int) (reset($menu[$legacyId])['id_parent'] ?? 0);
            $id = $this->writer->mapped('pm_menu', $legacyId);
            if ($id !== null && $legacyParent > 0 && ($newParent = $this->writer->mapped('pm_menu', $legacyParent)) !== null && !$this->writer->isDryRun()) {
                $parent->execute([':parent' => $newParent, ':id' => $id]);
            }
        }

        return $count;
    }

    /**
     * Widgets of free text: the text of the footer replaces that of this site,
     * the others are added. Widgets of another kind are those of this site.
     */
    private function importWidgets(): array
    {
        $counts = ['widgets' => 0, 'widgets_updated' => 0];
        $widgets = [];
        foreach ($this->source->rows('pm_widget', 'id,lang') as $row) {
            $widgets[(int) $row['id']][(int) ($row['lang'] ?? 0)] = $row;
        }
        $db = $this->writer->db();
        $types = array_flip(array_map('strval', $db->query('SELECT DISTINCT type FROM pm_widget')->fetchAll(PDO::FETCH_COLUMN)));
        $footer = $db->query("SELECT DISTINCT id FROM pm_widget WHERE type = '' AND allpages = 1 AND pos LIKE 'footer%' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
        $update = $db->prepare('UPDATE pm_widget SET title = :title, content = :content WHERE id = :id AND lang = :lang');
        $used = $this->writer->mappedList('pm_widget_updated', implode(',', array_keys($widgets)));
        foreach ($widgets as $legacyId => $rows) {
            if ($this->writer->mapped('pm_widget', $legacyId) !== null) {
                continue;
            }
            $first = $this->mainRow($rows);
            $type = (string) ($first['type'] ?? '');
            if ($type !== '') {
                if (!isset($types[$type])) {
                    $this->writer->note('content', 'widget_dropped', ['widget' => $legacyId, 'type' => $type, 'title' => (string) $first['title']]);
                }
                continue;
            }
            $target = null;
            if ((int) ($first['allpages'] ?? 0) === 1 && strpos((string) ($first['pos'] ?? ''), 'footer') === 0) {
                foreach ($footer as $candidate) {
                    if (!in_array((int) $candidate, $used, true)) {
                        $target = (int) $candidate;
                        break;
                    }
                }
            }
            if ($target !== null) {
                $used[] = $target;
                foreach ($rows as $legacyLang => $row) {
                    if (isset($this->languages[$legacyLang]) && !$this->writer->isDryRun()) {
                        $update->execute([':title' => (string) $row['title'], ':content' => (string) $row['content'], ':id' => $target, ':lang' => $this->languages[$legacyLang]]);
                    }
                }
                $this->writer->remember('pm_widget', $legacyId, $target);
                $this->writer->remember('pm_widget_updated', $legacyId, $target);
                $counts['widgets_updated']++;
                continue;
            }
            $id = $this->writer->nextId('pm_widget');
            foreach ($rows as $legacyLang => $row) {
                if (isset($this->languages[$legacyLang])) {
                    $this->writer->insert('pm_widget', ['id' => $id, 'lang' => $this->languages[$legacyLang],
                        'pages' => implode(',', $this->writer->mappedList('pm_page', $row['pages'] ?? ''))] + $row);
                }
            }
            $this->writer->remember('pm_widget', $legacyId, $id);
            $counts['widgets']++;
        }

        return $counts;
    }

    /**
     * Files of the media library, with their ids when they are free.
     */
    private function importMediaLibrary(): int
    {
        $count = 0;
        foreach ($this->source->rows('pm_media') as $row) {
            if (!$this->writer->exists('pm_media', (int) $row['id'])) {
                $this->writer->insert('pm_media', ['id' => (int) $row['id']]);
            }
        }
        foreach ($this->source->rows('pm_media_file') as $file) {
            $legacyId = (int) $file['id'];
            if ($this->writer->mapped('pm_media_file', $legacyId) !== null) {
                continue;
            }
            $id = $this->writer->exists('pm_media_file', $legacyId) ? $this->writer->nextId('pm_media_file') : $legacyId;
            if (!$this->writer->exists('pm_media', (int) $file['id_item'])) {
                $this->writer->insert('pm_media', ['id' => (int) $file['id_item']]);
            }
            $this->writer->insert('pm_media_file', ['id' => $id] + $file);
            if ($this->writer->copyMedia($this->source, 'media', 'media', $legacyId, $id) === 0) {
                $this->writer->note('media', 'file_missing', ['module' => 'media', 'file' => (string) $file['file']]);
            }
            $this->writer->remember('pm_media_file', $legacyId, $id);
            $count++;
        }

        return $count;
    }

    /**
     * Comments and reviews: only those published, as the old site kept
     * thousands of unwanted ones. The rated comments of the hotels become
     * their reviews (pm_hotel_review, not verified); the others keep their type.
     */
    private function importComments(): int
    {
        $sources = ['article' => ['pm_article', 'article'], 'page' => ['pm_page', 'page'], 'hotel' => ['pm_hotel', 'hotel'], 'activity' => ['pm_activity', 'hotel_activity'],
            'room' => ['pm_room', 'room']];
        $count = 0;
        $left = 0;
        foreach ($this->source->rows('pm_comment') as $row) {
            $legacyId = (int) $row['id'];
            if ($this->writer->mapped('pm_comment', $legacyId) !== null) {
                continue;
            }
            [$table, $type] = $sources[(string) ($row['item_type'] ?? '')] ?? [null, null];
            $item = $table !== null ? $this->writer->mapped($table, (int) $row['id_item']) : null;
            if ((int) ($row['checked'] ?? 0) !== 1 || $item === null) {
                $left++;
                continue;
            }
            // A rated comment of a hotel is one of its reviews, shown on its page without the mention of a verified stay.
            // So is that of one of its rooms (Panda Resort): this version has reviews of hotels, and no comments of rooms.
            $review = $type === 'hotel' ? LegacyValues::hotelReview($row, $item) : ($type === 'room' ? LegacyValues::hotelReview($row, $this->roomHotel($item)) : null);
            if ($review !== null) {
                $this->writer->remember('pm_comment', $legacyId, $this->writer->insert('pm_hotel_review', $review));
                $count++;
                continue;
            }
            if ($type === 'room') {
                $left++;
                continue;
            }
            $id = $this->writer->insert('pm_comment', ['item_type' => $type, 'id_item' => $item] + array_diff_key($row, ['id' => true]));
            $this->writer->remember('pm_comment', $legacyId, $id);
            $count++;
        }
        if ($left > 0) {
            $this->writer->note('content', 'comments_left_out', ['count' => $left]);
        }

        return $count;
    }

    /**
     * Settings of the old site: its payment settings and its availability
     * requests as those of the extension, then the settings of DevCarl CMS
     * it had under the same name, written to config/config.php. Secrets go
     * from a file to the other and are never shown.
     */
    private function stepSettings(): array
    {
        $setting = function (string $name): string {
            return trim((string) $this->source->setting($name, ''));
        };
        $payment = LegacyValues::paymentSettings($setting('PAYMENT_TYPE'), $setting('ENABLE_DOWN_PAYMENT') === '1',
            (float) $setting('DOWN_PAYMENT_RATE'), (float) $setting('DOWN_PAYMENT_AMOUNT'));
        $values = array_diff_key($payment, ['dropped' => true]);
        if ($setting('ENABLE_BOOKING_REQUESTS') !== '') {
            // The old site offered a request on the dates it had no room for, as this version does.
            $values['availability_requests'] = $setting('ENABLE_BOOKING_REQUESTS') === '1';
        }
        foreach ($payment['dropped'] as $method) {
            $this->writer->note('settings', 'payment_method_dropped', ['method' => $method]);
        }
        foreach (['paypal' => 'paypal_credentials_needed', 'check' => 'check_details_needed'] as $method => $code) {
            if (in_array($method, $payment['methods'], true)) {
                $this->writer->note('settings', $code);
            }
        }
        $store = new OptionStore($this->writer->db());
        $counts = ['settings' => 0];
        foreach ($values as $name => $value) {
            if (!$this->writer->isDryRun()) {
                $store->set(Settings::SCOPE, $name, $value);
            }
            $counts['settings']++;
        }
        Settings::reset();

        $core = [];
        foreach (self::CORE_SETTINGS as $name) {
            $value = $setting($name);
            if ($value === '' || !LegacyValues::validSetting($name, $value)) {
                continue;
            }
            if ($name === 'ADMIN_LANG_FILE' && !is_file($this->writer->siteRoot() . (defined('PMS_ADMIN_FOLDER') ? PMS_ADMIN_FOLDER : 'admin') . '/langs/' . $value)) {
                continue;
            }
            $core['PMS_' . $name] = $value;
        }
        // The keys of reCAPTCHA v2 (a box to tick) are refused by reCAPTCHA v3, which the forms of this version use.
        foreach (['CAPTCHA_PKEY' => 'captcha_keys_v3_needed', 'ANALYTICS_CODE' => 'analytics_code_dropped', 'CURRENCY_CONVERTER_KEY' => 'currency_converter_dropped'] as $name => $code) {
            if ($setting($name) !== '') {
                $this->writer->note('settings', $code);
            }
        }
        // The contact details the demo gave this site go when the old site has none of its own.
        $content = require dirname(__DIR__, 3) . '/demo/site.php';
        $demo = is_array($content['contact'] ?? null) ? $content['contact'] : [];
        $current = [];
        foreach (array_keys($demo) as $name) {
            $current[$name] = $this->writer->configValue($name);
        }
        $core += LegacyValues::demoContactLeft($demo, $current, $core);
        if (!in_array($setting('ADMIN_FOLDER'), ['', 'admin'], true)) {
            // The old site hid its administration under another name: this one keeps its own.
            $this->writer->note('settings', 'admin_folder_renamed');
        }
        try {
            $counts['site_settings'] = $this->writer->updateConfig($core);
        } catch (RuntimeException $exception) {
            // The file is not writable here: the settings are entered in the settings screen.
            $this->writer->note('settings', 'site_settings_not_written', ['settings' => implode(', ', array_keys($core))]);
        }

        return $counts;
    }

    /**
     * Last step: the rows every language needs, then the import is marked done.
     */
    private function stepFinish(): array
    {
        $counts = ['rows_translated' => $this->completeLanguages()];
        $this->writer->remember('finished', 1, time());

        return $counts;
    }

    /**
     * Rows of the main language copied into the languages that lack them, as
     * "Complete the language" does in the administration: the tables whose
     * key is (id, lang), those referred to first.
     *
     * @return int Rows added.
     */
    private function completeLanguages(): int
    {
        $db = $this->writer->db();
        $keys = [];
        $statement = $db->query("SELECT TABLE_NAME, GROUP_CONCAT(COLUMN_NAME ORDER BY ORDINAL_POSITION) FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'PRIMARY' GROUP BY TABLE_NAME");
        foreach ($statement->fetchAll(PDO::FETCH_NUM) as [$table, $columns]) {
            if ($columns === 'id,lang' && $table !== 'pm_lang' && preg_match('/^pm_[a-z_]+$/', $table)) {
                $keys[$table] = [];
            }
        }
        $statement = $db->query('SELECT DISTINCT TABLE_NAME, REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL');
        foreach ($statement->fetchAll(PDO::FETCH_NUM) as [$table, $referenced]) {
            if (isset($keys[$table], $keys[$referenced]) && $table !== $referenced) {
                $keys[$table][] = $referenced;
            }
        }
        // Each table after those it refers to.
        $ordered = [];
        $seen = [];
        $visit = static function (string $table) use (&$visit, &$ordered, &$seen, $keys): void {
            if (isset($seen[$table])) {
                return;
            }
            $seen[$table] = true;
            foreach ($keys[$table] as $referenced) {
                $visit($referenced);
            }
            $ordered[] = $table;
        };
        foreach (array_keys($keys) as $table) {
            $visit($table);
        }
        $languages = array_map('intval', $db->query('SELECT id FROM pm_lang WHERE id <> ' . (int) $this->mainLang)->fetchAll(PDO::FETCH_COLUMN));
        $added = 0;
        foreach ($ordered as $table) {
            $columns = $this->writer->columns($table);
            $select = implode(', ', array_map(static function (string $column): string {
                return $column === 'lang' ? ':lang' : 'm.`' . $column . '`';
            }, $columns));
            $sql = 'INSERT INTO `' . $table . '` (`' . implode('`, `', $columns) . '`) SELECT ' . $select . ' FROM `' . $table . '` m
                WHERE m.lang = :main AND NOT EXISTS (SELECT 1 FROM `' . $table . '` x WHERE x.id = m.id AND x.lang = :other) ORDER BY m.id';
            foreach ($languages as $lang) {
                if ($this->writer->isDryRun()) {
                    continue;
                }
                $insert = $db->prepare($sql);
                $insert->execute([':lang' => $lang, ':main' => $this->mainLang, ':other' => $lang]);
                $added += $insert->rowCount();
            }
        }

        return $added;
    }

    // Helpers.

    /**
     * Copies the items of a multilingual legacy table (one row per language),
     * with their files, keeping their ids.
     *
     * @return int Items copied.
     */
    private function copyItems(string $legacyTable, string $table, callable $transform, bool $files = true, ?string $legacyModule = null, ?string $module = null): int
    {
        if (!$this->source->hasTable($legacyTable)) {
            return 0;
        }
        $legacyModule = $legacyModule ?? substr($legacyTable, 3);
        $module = $module ?? substr($table, 3);
        $byId = [];
        foreach ($this->source->rows($legacyTable, 'id,lang') as $row) {
            $byId[(int) $row['id']][] = $row;
        }
        $count = 0;
        foreach ($byId as $legacyId => $rows) {
            if ($this->writer->mapped($legacyTable, $legacyId) !== null) {
                continue;
            }
            foreach ($rows as $row) {
                // Before 6.1.0, destinations had no language: the same row for each one.
                $langs = isset($row['lang']) ? (isset($this->languages[(int) $row['lang']]) ? [$this->languages[(int) $row['lang']]] : []) : array_keys($this->tags);
                foreach ($langs as $lang) {
                    $new = $transform($row);
                    $new['id'] = $legacyId;
                    $new['lang'] = $lang;
                    $this->writer->insert($table, $new);
                }
            }
            $this->writer->remember($legacyTable, $legacyId, $legacyId);
            $count++;
        }
        if ($files && $this->source->hasTable($legacyTable . '_file')) {
            $copiedFiles = [];
            foreach ($this->source->rows($legacyTable . '_file', 'id,lang') as $file) {
                $legacyFile = (int) $file['id'];
                if ($this->writer->mapped($legacyTable . '_file', $legacyFile) !== null || $this->writer->mapped($legacyTable, (int) $file['id_item']) === null) {
                    continue;
                }
                $langs = isset($this->languages[(int) ($file['lang'] ?? 0)]) ? [$this->languages[(int) $file['lang']]] : array_keys($this->tags);
                foreach ($langs as $lang) {
                    $this->writer->insert($table . '_file', ['lang' => $lang] + $file);
                }
                // Files of a multilingual item are one per language, with the same id: copy once.
                if (!array_key_exists($legacyFile, $copiedFiles)) {
                    $copiedFiles[$legacyFile] = $this->writer->copyMedia($this->source, $legacyModule, $module, $legacyFile, $legacyFile);
                    if ($copiedFiles[$legacyFile] === 0 && ($file['type'] ?? 'image') === 'image') {
                        $this->writer->note('media', 'file_missing', ['module' => $module, 'file' => (string) $file['file']]);
                    }
                }
            }
            foreach (array_keys($copiedFiles) as $legacyFile) {
                $this->writer->remember($legacyTable . '_file', $legacyFile, $legacyFile);
            }
        }

        return $count;
    }

    /**
     * The property of a site of one hotel: Panda Resort 4 to 8 has no table of hotels. It is made of the settings
     * of the old site, the first place of its map and its home page (LegacyValues::property()), with the photos of
     * its slides. Hotel 0 of the old site is mapped to it: its rooms, bookings, services and reviews belong to it.
     *
     * @return int 1 when the property is created, 0 when it already was.
     */
    private function createProperty(): int
    {
        if ($this->writer->mapped('pm_hotel', 0) !== null) {
            return 0;
        }
        $settings = [];
        foreach (['OWNER', 'SITE_TITLE', 'ADDRESS', 'PHONE', 'MOBILE', 'EMAIL'] as $name) {
            $settings[$name] = (string) $this->source->setting($name, '');
        }
        $location = $this->source->rows('pm_location')[0] ?? null;
        $homes = [];
        foreach ($this->source->rows('pm_page', 'id,lang') as $row) {
            if ((string) ($row['page_model'] ?? '') === 'home' && !isset($homes[(int) ($row['lang'] ?? 0)])) {
                $homes[(int) ($row['lang'] ?? 0)] = $row;
            }
        }
        $id = $this->writer->exists('pm_hotel', 1) ? $this->writer->nextId('pm_hotel') : 1;
        foreach ($this->languages as $legacyLang => $lang) {
            $home = $homes[$legacyLang] ?? $this->mainRow($homes);
            $this->writer->insert('pm_hotel', ['id' => $id, 'lang' => $lang, 'add_date' => time()]
                + LegacyValues::property($settings, $location, ['text' => self::pageText($home)] + $home));
        }
        $this->writer->remember('pm_hotel', 0, $id);
        // Its photos: those of the slides of the old site, the pictures of its home page.
        $copied = [];
        foreach ($this->source->rows('pm_slide_file', 'rank,id') as $file) {
            $legacyFile = (int) $file['id'];
            $langs = isset($this->languages[(int) ($file['lang'] ?? 0)]) ? [$this->languages[(int) $file['lang']]] : array_keys($this->tags);
            foreach ($langs as $lang) {
                $this->writer->insert('pm_hotel_file', ['lang' => $lang, 'id_item' => $id] + $file);
            }
            if (!array_key_exists($legacyFile, $copied)) {
                $copied[$legacyFile] = $this->writer->copyMedia($this->source, 'slide', 'hotel', $legacyFile, $legacyFile);
                if ($copied[$legacyFile] === 0 && ($file['type'] ?? 'image') === 'image') {
                    $this->writer->note('media', 'file_missing', ['module' => 'hotel', 'file' => (string) $file['file']]);
                }
            }
        }

        return 1;
    }

    /**
     * Hotels here of a legacy activity.
     *
     * @return int[]
     */
    private function activityHotels(int $legacyActivity): array
    {
        $activity = $this->writer->mapped('pm_activity', $legacyActivity);
        if ($activity === null) {
            return [];
        }
        $statement = $this->writer->db()->prepare('SELECT hotels FROM pm_hotel_activity WHERE id = :id LIMIT 1');
        $statement->execute([':id' => $activity]);

        return LegacyValues::ids((string) $statement->fetchColumn());
    }

    private function facilityIcon(int $facility): ?string
    {
        static $files = null;
        if ($files === null) {
            $files = [];
            foreach ($this->source->rows('pm_facility_file', 'id') as $file) {
                $files[(int) $file['id_item']] = $files[(int) $file['id_item']] ?? (string) $file['file'];
            }
        }
        $icon = isset($files[$facility]) ? LegacyValues::facilityIcon($files[$facility]) : null;
        if ($icon === null) {
            $this->writer->note('catalogue', 'facility_icon', ['facility' => $facility, 'file' => $files[$facility] ?? '']);
        }

        return $icon ?? 'check';
    }

    private function importCalendars(): int
    {
        $count = 0;
        foreach ($this->source->rows('pm_room_calendar') as $row) {
            $room = $this->writer->mapped('pm_room', (int) $row['id_room']);
            if ($room === null || $this->writer->mapped('pm_room_calendar', (int) $row['id']) !== null || trim((string) ($row['url'] ?? '')) === '') {
                continue;
            }
            $url = trim((string) $row['url']);
            $id = $this->writer->insert('pm_room_calendar', [
                // A legacy calendar belongs to a room type: here, to its first room.
                'id_hotel' => $this->roomHotel($room), 'id_room' => $room, 'unit' => 1, 'title' => (string) ($row['title'] ?? ''),
                'platform' => CalendarPlatform::fromUrl($url), 'url' => $url, 'token' => bin2hex(random_bytes(16)), 'import_blocks' => '', 'checked' => 1,
                'next_sync_at' => time(), 'add_date' => time(), 'edit_date' => time()
            ]);
            $this->writer->remember('pm_room_calendar', (int) $row['id'], $id);
            $count++;
        }

        return $count;
    }

    private function insertClosing(int $room, int $hotel, int $start, int $end, ?int $quantity, ?string $note): int
    {
        // The legacy closes the nights before its end date; without a number of rooms, the whole room type.
        if ($quantity === null || $quantity <= 0) {
            $statement = $this->writer->db()->prepare('SELECT stock FROM pm_room WHERE id = :id LIMIT 1');
            $statement->execute([':id' => $room]);
            $quantity = max(1, (int) $statement->fetchColumn());
        }

        return $this->writer->insert('pm_room_closing', [
            'id_hotel' => $hotel, 'id_room' => $room, 'start_date' => $start, 'end_date' => max($start, $end - 86400),
            'quantity' => $quantity, 'note' => $note !== null ? 'Import' : '', 'checked' => 1
        ]);
    }

    private function importTaxes(): int
    {
        if (!$this->source->hasTable('pm_tax')) {
            return 0;
        }
        $included = [];
        $added = [];
        $hotels = [];
        foreach (['pm_rate' => 'id_room', 'pm_service' => 'rooms', 'pm_activity_session' => null] as $table => $rooms) {
            foreach ($this->source->rows($table) as $row) {
                $hotelIds = [];
                if ($rooms !== null) {
                    foreach ($this->writer->mappedList('pm_room', $row[$rooms] ?? '') as $room) {
                        $hotelIds[] = $this->roomHotel($room);
                    }
                }
                if (!empty($row['id_tax'])) {
                    $included[(int) $row['id_tax']] = true;
                    foreach ($hotelIds as $hotel) {
                        $hotels[(int) $row['id_tax']][$hotel] = true;
                    }
                }
                foreach (LegacyValues::ids($row['taxes'] ?? '') as $tax) {
                    $added[$tax] = true;
                    foreach ($hotelIds as $hotel) {
                        $hotels[$tax][$hotel] = true;
                    }
                }
            }
        }
        $allHotels = count($this->writer->db()->query('SELECT DISTINCT id FROM pm_hotel')->fetchAll(PDO::FETCH_COLUMN));
        $count = 0;
        $byId = [];
        foreach ($this->source->rows('pm_tax', 'id,lang') as $row) {
            $byId[(int) $row['id']][] = $row;
            $this->taxValues[(int) $row['id']] = (float) $row['value'];
        }
        foreach ($byId as $legacyId => $rows) {
            if ($this->writer->mapped('pm_tax', $legacyId) !== null) {
                continue;
            }
            $type = LegacyValues::taxType(isset($included[$legacyId]), isset($added[$legacyId]));
            if ($type['both']) {
                $this->writer->note('rates', 'tax_included_and_added', ['tax' => $legacyId]);
            }
            $used = array_keys($hotels[$legacyId] ?? []);
            sort($used);
            foreach ($rows as $row) {
                if (!isset($this->languages[(int) $row['lang']])) {
                    continue;
                }
                $this->writer->insert('pm_tax', [
                    'id' => $legacyId, 'lang' => $this->languages[(int) $row['lang']], 'name' => (string) $row['name'], 'type' => $type['type'],
                    'value' => (float) $row['value'], 'min_age' => 0, 'hotels' => count($used) > 0 && count($used) < $allHotels ? implode(',', $used) : '',
                    'checked' => (int) ($row['checked'] ?? 1), 'rank' => (int) ($row['rank'] ?? $legacyId)
                ]);
            }
            $this->writer->remember('pm_tax', $legacyId, $legacyId);
            $count++;
        }

        return $count;
    }

    /**
     * VAT included in a legacy price: its tax `id_tax`, else its `vat_rate` (before 4.3.0).
     */
    private function vatOf(array $row): float
    {
        if (!$this->taxValues && $this->source->hasTable('pm_tax')) {
            foreach ($this->source->rows('pm_tax', 'id,lang') as $tax) {
                $this->taxValues[(int) $tax['id']] = (float) $tax['value'];
            }
        }
        if (!empty($row['id_tax']) && isset($this->taxValues[(int) $row['id_tax']])) {
            return $this->taxValues[(int) $row['id_tax']];
        }

        return (float) ($row['vat_rate'] ?? 0);
    }

    /**
     * @param array<int,string> $titles Language id here => title.
     * @param array<int,string>|string $descriptions
     */
    private function insertService(int $hotel, array $rooms, array $titles, $descriptions, int $price, string $basis, string $target, float $vat,
        bool $mandatory, int $maxQuantity, ?int $start, ?int $end, int $checked = 1): int
    {
        $id = $this->writer->nextId('pm_service');
        $fallback = $titles[$this->mainLang] ?? (reset($titles) ?: '');
        foreach ($this->tags as $lang => $tag) {
            $this->writer->insert('pm_service', [
                'id' => $id, 'lang' => $lang, 'id_hotel' => $hotel, 'rooms' => implode(',', $rooms), 'title' => $titles[$lang] ?? $fallback,
                'descr' => is_array($descriptions) ? ($descriptions[$lang] ?? '') : $descriptions, 'price' => self::amount($price), 'basis' => $basis,
                'target' => $target, 'vat_rate' => $vat, 'mandatory' => $mandatory ? '1' : '', 'max_quantity' => $maxQuantity,
                'start_date' => $start, 'end_date' => $end, 'icon' => null, 'checked' => $checked, 'rank' => $id
            ]);
        }

        return $id;
    }

    /**
     * Titles in the languages here, from French and English texts (English for the others).
     *
     * @param array{fr:string,en:string} $texts
     * @return array<int,string>
     */
    private function texts(array $texts): array
    {
        $titles = [];
        foreach ($this->tags as $lang => $tag) {
            $titles[$lang] = $texts[$tag] ?? $texts['en'];
        }

        return $titles;
    }

    /**
     * Packages of the legacy by id (negative ids for those of the rate types before 4.4.0).
     */
    private function packages(): array
    {
        $packages = [];
        foreach ($this->source->rows('pm_package') as $row) {
            $packages[(int) $row['id']] = ['name' => (string) $row['name'], 'days' => LegacyValues::ids($row['days'] ?? ''), 'min_nights' => (int) ($row['min_nights'] ?? 0),
                'max_nights' => (int) ($row['max_nights'] ?? 0), 'day_start' => !empty($row['day_start']) ? (int) $row['day_start'] : null,
                'day_end' => !empty($row['day_end']) ? (int) $row['day_end'] : null];
        }
        $i = 0;
        foreach (LegacyValues::packagesBefore440() as $package) {
            $packages[-(++$i)] = $package + ['day_start' => null, 'day_end' => null];
        }

        return $packages;
    }

    private function alreadyPriced(int $room): bool
    {
        $statement = $this->writer->db()->prepare('SELECT 1 FROM pm_rate WHERE id_room = :room LIMIT 1');
        $statement->execute([':room' => $room]);

        return $statement->fetchColumn() !== false;
    }

    private function roomHotel(int $room): int
    {
        static $hotels = [];
        if (!isset($hotels[$room])) {
            $statement = $this->writer->db()->prepare('SELECT id_hotel FROM pm_room WHERE id = :id LIMIT 1');
            $statement->execute([':id' => $room]);
            $hotels[$room] = (int) $statement->fetchColumn();
        }

        return $hotels[$room];
    }

    private function langByTag(string $tag): ?int
    {
        $statement = $this->writer->db()->prepare('SELECT id FROM pm_lang WHERE tag = :tag LIMIT 1');
        $statement->execute([':tag' => $tag]);
        $id = $statement->fetchColumn();

        return $id !== false ? (int) $id : null;
    }

    private function loadLanguages(): void
    {
        $this->tags = [];
        foreach ($this->writer->db()->query('SELECT id, tag, main FROM pm_lang ORDER BY main DESC, `rank`, id')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $this->tags[(int) $row['id']] = strtolower(substr((string) $row['tag'], 0, 2));
            if ((int) $row['main'] === 1 || $this->mainLang === 0) {
                $this->mainLang = $this->mainLang ?: (int) $row['id'];
            }
        }
        $this->languages = [];
        foreach ($this->source->languages() as $legacyId => $language) {
            $id = $this->langByTag($language['tag']);
            if ($id !== null) {
                $this->languages[$legacyId] = $id;
            }
        }
    }

    private static function locale(string $tag): string
    {
        $locales = ['fr' => 'fr_FR', 'en' => 'en_GB', 'ar' => 'ar_MA', 'de' => 'de_DE', 'es' => 'es_ES', 'it' => 'it_IT', 'pt' => 'pt_PT', 'nl' => 'nl_NL', 'ru' => 'ru_RU'];

        return $locales[$tag] ?? $tag;
    }

    private static function timestamp(string $date): int
    {
        [$y, $m, $d] = array_map('intval', explode('-', $date));

        return gmmktime(0, 0, 0, $m, $d, $y);
    }

    /**
     * A legacy amount (a float in the currency) as a decimal(10,2) value.
     */
    private static function money($amount): string
    {
        return number_format(round((float) $amount, 2), 2, '.', '');
    }

    /**
     * VAT of a legacy booking line: its amount less its amount without tax (7.0.0 and later).
     */
    private static function vatPart(array $line): float
    {
        return isset($line['ex_tax']) && (float) $line['ex_tax'] > 0 ? max(0.0, (float) $line['amount'] - (float) $line['ex_tax']) : 0.0;
    }

    /**
     * Cents as a decimal(10,2) value.
     */
    private static function amount(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
