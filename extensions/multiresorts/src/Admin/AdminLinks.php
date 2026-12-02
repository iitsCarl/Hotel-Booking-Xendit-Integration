<?php

namespace DevCarl\Extensions\Multiresorts\Admin;

use DevCarl\Common\Services\Csrf;
use DevCarl\Common\Services\OptionStore;
use DevCarl\Common\Utils\DbUtils;
use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Extensions\Multiresorts\Admin\Rates\RatesAccess;
use DevCarl\Extensions\Multiresorts\Booking\BookingStatus;
use DevCarl\Extensions\Multiresorts\Demo\NewSite;
use DevCarl\Extensions\Multiresorts\Edition;
use DevCarl\Extensions\Multiresorts\Import\Legacy\ImportReport;
use DevCarl\Extensions\Multiresorts\Import\Legacy\LegacyImporter;
use DevCarl\Extensions\Multiresorts\Pricing\Stay;
use DevCarl\Extensions\Multiresorts\Repositories\AvailabilityRequestRepository;
use DevCarl\Extensions\Multiresorts\Repositories\CalendarRepository;
use DevCarl\Extensions\Multiresorts\Repositories\OwnerRequestRepository;
use DevCarl\Extensions\Multiresorts\Repositories\ReviewRepository;
use DevCarl\Extensions\Multiresorts\Settings;
use DevCarl\Extensions\Multiresorts\Setup\CatalogStart;
use DevCarl\Extensions\Multiresorts\Setup\WaitingContent;

/**
 * Links to the Multi Resorts screens in the administration: a button to the
 * rates calendar in the lists of the modules related to prices, and a
 * dashboard block with the booking requests waiting for the hotel.
 */
final class AdminLinks
{
    private const RELATED_MODULES = ['hotel', 'room', 'rate_plan', 'tax'];

    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * admin.list_actions filter.
     */
    public function listActions(string $html, string $module, $adminContext): string
    {
        if ($module === 'booking' && $adminContext->can('booking', 'edit')) {
            $html = '<a href="module=booking&amp;view=edit" class="btn btn-primary">'
                . '<i class="fa-light fa-fw fa-plus"></i><span class="d-none d-sm-inline-block"> '
                . HtmlUtils::escape($adminContext->texts['MR_NEW_BOOKING'] ?? 'New booking') . '</span></a> ' . $html;
        }
        if ($module === 'booking' && $adminContext->can('booking', 'view')) {
            $html = '<a href="module=booking&amp;view=planning" class="btn btn-outline-primary">'
                . '<i class="fa-light fa-fw fa-calendar-days"></i><span class="d-none d-sm-inline-block"> '
                . HtmlUtils::escape($adminContext->texts['MR_PLANNING'] ?? 'Planning') . '</span></a> ' . $html;
        }
        if ($module === 'hotel' && $adminContext->can('hotel', 'edit')) {
            $html = '<a href="module=hotel&amp;view=calendars" class="btn btn-outline-primary">'
                . '<i class="fa-light fa-fw fa-calendar"></i><span class="d-none d-sm-inline-block"> '
                . HtmlUtils::escape($adminContext->texts['MR_HOTEL_CALENDARS'] ?? 'Calendars') . '</span></a> ' . $html;
        }
        // Taxes and payments of each property: Panda Resort sets them once, in the settings of the site.
        if ($module === 'hotel' && $adminContext->can('hotel', 'edit') && !Edition::isResort()) {
            $html = '<a href="module=hotel&amp;view=taxes" class="btn btn-outline-primary">'
                . '<i class="fa-light fa-fw fa-receipt"></i><span class="d-none d-sm-inline-block"> '
                . HtmlUtils::escape($adminContext->texts['MR_HOTEL_TAXES'] ?? 'Taxes') . '</span></a> ' . $html;
            $html = '<a href="module=hotel&amp;view=payments" class="btn btn-outline-primary">'
                . '<i class="fa-light fa-fw fa-credit-card"></i><span class="d-none d-sm-inline-block"> '
                . HtmlUtils::escape($adminContext->texts['MR_HOTEL_PAYMENTS'] ?? 'Payments') . '</span></a> ' . $html;
        }
        // The currencies of the site, with the rates at which their prices are shown.
        if ($module === 'currency' && $adminContext->can('exchange_rate', 'view')) {
            $html = '<a href="module=exchange_rate&amp;view=list" class="btn btn-outline-primary">'
                . '<i class="fa-light fa-fw fa-coins"></i><span class="d-none d-sm-inline-block"> '
                . HtmlUtils::escape($adminContext->texts['MR_RATES_TITLE'] ?? 'Exchange rates') . '</span></a> ' . $html;
        }
        if (!in_array($module, self::RELATED_MODULES, true) || !$adminContext->can('rate', 'view')) {
            return $html;
        }

        return $this->ratesButton($adminContext, 'btn btn-outline-primary') . ' ' . $html;
    }

    /**
     * admin.dashboard action.
     */
    public function dashboard($adminContext): void
    {
        $this->catalogStart($adminContext);

        if ($adminContext->can('booking', 'view')) {
            $pending = $this->pendingBookings($adminContext);
            if ($pending > 0) {
                $message = sprintf($pending > 1
                    ? ($adminContext->texts['MR_PENDING_BOOKINGS'] ?? '%d booking requests are waiting for your confirmation.')
                    : ($adminContext->texts['MR_PENDING_BOOKING'] ?? '%d booking request is waiting for your confirmation.'), $pending);
                echo '<section class="mt-4"><div class="alert alert-warning d-flex flex-wrap align-items-center gap-3 mb-0">'
                    . '<i class="fa-light fa-fw fa-calendar-check fa-2x" aria-hidden="true"></i>'
                    . '<div class="flex-fill">' . HtmlUtils::escape($message) . '</div>'
                    . '<a class="btn btn-warning" href="module=booking&amp;view=list">' . HtmlUtils::escape($adminContext->texts['MR_BOOKINGS'] ?? 'Bookings') . '</a>'
                    . '</div></section>';
            }
        }

        if ($adminContext->can('booking', 'view')) {
            $this->calendarAlert($adminContext);
        }

        if ($adminContext->can('availability_request', 'view')) {
            $hotels = (new RatesAccess($this->db, RatesAccess::language()))->hotels();
            $waiting = (new AvailabilityRequestRepository($this->db))->countNew(array_keys($hotels));
            if ($waiting > 0) {
                $message = sprintf($waiting > 1
                    ? ($adminContext->texts['MR_REQUEST_DASHBOARD'] ?? '%d guests are waiting for an answer to their request for a stay the site could not sell.')
                    : ($adminContext->texts['MR_REQUEST_DASHBOARD_ONE'] ?? '%d guest is waiting for an answer to their request for a stay the site could not sell.'), $waiting);
                echo '<section class="mt-4"><div class="alert alert-warning d-flex flex-wrap align-items-center gap-3 mb-0">'
                    . '<i class="fa-light fa-fw fa-envelope fa-2x" aria-hidden="true"></i>'
                    . '<div class="flex-fill">' . HtmlUtils::escape($message) . '</div>'
                    . '<a class="btn btn-warning" href="module=availability_request&amp;view=list">' . HtmlUtils::escape($adminContext->texts['MR_AVAILABILITY_REQUESTS_TITLE'] ?? 'Requests when full') . '</a>'
                    . '</div></section>';
            }
        }

        // Reviews of the guests, which the administration checks before they are published.
        if ($adminContext->can('hotel_review', 'publish')) {
            $hotels = (new RatesAccess($this->db, RatesAccess::language()))->hotels();
            $waiting = (new ReviewRepository($this->db))->countPending(array_keys($hotels));
            if ($waiting > 0) {
                $message = sprintf($waiting > 1
                    ? ($adminContext->texts['MR_REVIEWS_DASHBOARD'] ?? '%d guest reviews are waiting for your check.')
                    : ($adminContext->texts['MR_REVIEWS_DASHBOARD_ONE'] ?? '%d guest review is waiting for your check.'), $waiting);
                echo '<section class="mt-4"><div class="alert alert-info d-flex flex-wrap align-items-center gap-3 mb-0">'
                    . '<i class="fa-light fa-fw fa-star fa-2x" aria-hidden="true"></i>'
                    . '<div class="flex-fill">' . HtmlUtils::escape($message) . '</div>'
                    . '<a class="btn btn-primary" href="module=hotel_review&amp;view=list&amp;status=pending">' . HtmlUtils::escape($adminContext->texts['MR_REVIEWS_TITLE'] ?? 'Guest reviews') . '</a>'
                    . '</div></section>';
            }
        }

        if ($adminContext->can('owner_request', 'view')) {
            $waiting = (new OwnerRequestRepository($this->db))->countPending();
            if ($waiting > 0) {
                $message = sprintf($waiting > 1
                    ? ($adminContext->texts['MR_OWNER_DASHBOARD'] ?? '%d hotel owners are waiting for an answer to their application.')
                    : ($adminContext->texts['MR_OWNER_DASHBOARD_ONE'] ?? '%d hotel owner is waiting for an answer to their application.'), $waiting);
                echo '<section class="mt-4"><div class="alert alert-info d-flex flex-wrap align-items-center gap-3 mb-0">'
                    . '<i class="fa-light fa-fw fa-hotel fa-2x" aria-hidden="true"></i>'
                    . '<div class="flex-fill">' . HtmlUtils::escape($message) . '</div>'
                    . '<a class="btn btn-primary" href="module=owner_request&amp;view=list">' . HtmlUtils::escape($adminContext->texts['MR_OWNER_REQUESTS'] ?? 'Owner applications') . '</a>'
                    . '</div></section>';
            }
        }

        // Hotels completed by their owners, which only the administration publishes.
        if ($adminContext->can('hotel', 'publish')) {
            $drafts = $this->ownerDrafts();
            if ($drafts > 0) {
                $message = sprintf($drafts > 1
                    ? ($adminContext->texts['MR_OWNER_DRAFTS'] ?? '%d hotels of owners are not published yet: check them, then publish them.')
                    : ($adminContext->texts['MR_OWNER_DRAFT'] ?? '%d hotel of an owner is not published yet: check it, then publish it.'), $drafts);
                echo '<section class="mt-4"><div class="alert alert-info d-flex flex-wrap align-items-center gap-3 mb-0">'
                    . '<i class="fa-light fa-fw fa-hotel fa-2x" aria-hidden="true"></i>'
                    . '<div class="flex-fill">' . HtmlUtils::escape($message) . '</div>'
                    . '<a class="btn btn-primary" href="module=hotel&amp;view=list">' . HtmlUtils::escape($adminContext->texts['MR_HOTELS'] ?? 'Hotels') . '</a>'
                    . '</div></section>';
            }
        }

        if (($_SESSION['user']['type'] ?? '') === 'administrator') {
            $this->importAlert($adminContext);
        }

        if (!$adminContext->can('rate', 'view')) {
            return;
        }
        $title = $adminContext->texts['MR_RATES_DASHBOARD'] ?? 'Rates and availability';
        $notice = $adminContext->texts['MR_RATES_DASHBOARD_NOTICE'] ?? '';
        echo '<section class="mt-4"><div class="card"><div class="card-body d-flex flex-wrap align-items-center gap-3">'
            . '<i class="fa-light fa-fw fa-calendar fa-2x text-primary" aria-hidden="true"></i>'
            . '<div class="flex-fill"><h2 class="h5 mb-1">' . HtmlUtils::escape($title) . '</h2>'
            . '<p class="text-muted mb-0 small">' . HtmlUtils::escape($notice) . '</p></div>'
            . $this->ratesButton($adminContext, 'btn btn-primary')
            . '</div></div></section>';
    }

    /**
     * The start of the catalogue (CatalogStart): while the site has no
     * property, the first one to create, or the demo catalogue to install to
     * try; while its properties wait to be published, the publication that
     * brings the booking pages out.
     */
    private function catalogStart($adminContext): void
    {
        $texts = $adminContext->texts;
        $count = function (string $sql): int {
            $statement = $this->db->query($sql);
            return $statement !== false ? (int) $statement->fetchColumn() : 0;
        };
        $hotels = $count('SELECT COUNT(DISTINCT id) FROM pm_hotel');
        $trash = DbUtils::dbTrashExclusion($this->db, 'hotel', 'pm_hotel');
        $published = $hotels > 0 ? $count('SELECT COUNT(DISTINCT id) FROM pm_hotel WHERE checked = 1' . ($trash !== '' ? ' AND ' . $trash : '')) : 0;
        $waiting = WaitingContent::waiting($this->db) !== [];
        $state = CatalogStart::state($adminContext->can('hotel', 'add'), $hotels, $published, $waiting);
        if ($state === null) {
            return;
        }
        if ($state === CatalogStart::UNPUBLISHED) {
            echo '<section class="mt-4 mr-catalog-start"><div class="alert alert-info d-flex flex-wrap align-items-center gap-3 mb-0">'
                . '<i class="fa-light fa-fw fa-hotel fa-2x" aria-hidden="true"></i>'
                . '<div class="flex-fill">' . HtmlUtils::escape($texts['MR_START_UNPUBLISHED'] ?? 'Your properties are not published yet: the booking pages, their menu entries and the blocks of the home page appear on your site with the first one.') . '</div>'
                . '<a class="btn btn-primary" href="module=hotel&amp;view=list">' . HtmlUtils::escape($texts['MR_HOTELS'] ?? 'Hotels') . '</a>'
                . '</div></section>';
            return;
        }
        $demo = '';
        $destinations = $count('SELECT COUNT(DISTINCT id) FROM pm_destination');
        // The catalogue of eleven hotels in ten destinations is a demonstration of Multi Resorts only.
        if (!Edition::isResort() && CatalogStart::offersDemo(($_SESSION['user']['type'] ?? '') === 'administrator', $hotels, $destinations, defined('PMS_DEMO') && PMS_DEMO == 1)) {
            $catalog = json_decode((string) @file_get_contents(dirname(__DIR__, 2) . '/demo/catalog.json'), true);
            $size = static function (string $table) use ($catalog): int {
                return count(array_unique(array_column(is_array($catalog) ? ($catalog['tables'][$table] ?? []) : [], 'id')));
            };
            $demo = '<form method="post" action="module=hotel&amp;view=demo_catalog" class="mt-3 pt-3 border-top">'
                . '<input type="hidden" name="csrf_token" value="' . HtmlUtils::escape(Csrf::generateToken()) . '">'
                . '<button type="submit" name="action" value="install" class="btn btn-outline-primary">'
                . '<i class="fa-light fa-fw fa-wand-magic-sparkles" aria-hidden="true"></i> ' . HtmlUtils::escape($texts['MR_START_DEMO'] ?? 'Install the demo catalogue') . '</button>'
                . '<p class="small text-muted mt-2 mb-0">' . HtmlUtils::escape(sprintf(
                    $texts['MR_START_DEMO_NOTICE'] ?? 'To try the booking engine: %d fictitious properties in %d destinations, with their rooms, rates, activities and photos, published on your site at once. You then edit, unpublish or delete them.',
                    $size('pm_hotel'),
                    $size('pm_destination')
                )) . '</p></form>';
        }
        echo '<section class="mt-4 mr-catalog-start"><div class="card"><div class="card-body d-flex flex-wrap align-items-start gap-3">'
            . '<i class="fa-light fa-fw fa-hotel fa-2x text-primary" aria-hidden="true"></i>'
            . '<div class="flex-fill"><h2 class="h5 mb-1">' . HtmlUtils::escape($texts['MR_START_TITLE'] ?? 'Welcome to Multi Resorts') . '</h2>'
            . '<p class="text-muted mb-3">' . HtmlUtils::escape(($texts['MR_START_TEXT'] ?? 'Create your first property, with its rooms, rates and photos, then publish it.')
                . ($waiting ? ' ' . ($texts['MR_START_WAITING'] ?? 'Until then, your visitors see nothing of the booking engine: its pages, their menu entries and its blocks of the home page appear with the first property published.') : '')) . '</p>'
            . '<a class="btn btn-primary" href="module=hotel&amp;view=form&amp;id=0"><i class="fa-light fa-fw fa-plus" aria-hidden="true"></i> ' . HtmlUtils::escape($texts['MR_START_CREATE'] ?? 'Create my first property') . '</a>'
            . $demo
            . '</div></div></div></section>';
    }

    /**
     * Import of a legacy site: offered to a new site without bookings (the
     * import replaces the content of the site), to go on when it stopped,
     * and its points to check for a month after it.
     */
    private function importAlert($adminContext): void
    {
        $texts = $adminContext->texts;
        $report = (new OptionStore($this->db))->get(Settings::SCOPE, LegacyImporter::REPORT, []);
        $report = is_array($report) ? $report : [];
        $style = 'info';
        if (!empty($report['finished'])) {
            $toDo = count(array_filter(ImportReport::groups($report), static function (array $group): bool {
                return $group['action'];
            }));
            if ($toDo === 0 || (int) $report['finished'] < time() - 30 * 86400) {
                return;
            }
            $message = sprintf($texts['MR_IMPORT_DASHBOARD_DONE'] ?? 'Import of your previous site: %d points to check.', $toDo);
            $style = 'warning';
        } elseif (!empty($report['steps'])) {
            $message = $texts['MR_IMPORT_DASHBOARD_PAUSED'] ?? 'The import of your previous site is not finished.';
            $style = 'warning';
        } else {
            $statement = $this->db->query('SELECT COUNT(*) FROM pm_booking');
            if ($statement === false || (int) $statement->fetchColumn() > 0 || !NewSite::check($this->db)) {
                return;
            }
            $message = $texts['MR_IMPORT_DASHBOARD_NEW'] ?? 'Moving from Panda Multi Resorts 4 to 8? Import the data of your previous site.';
        }
        echo '<section class="mt-4"><div class="alert alert-' . $style . ' d-flex flex-wrap align-items-center gap-3 mb-0">'
            . '<i class="fa-light fa-fw fa-file-arrow-down fa-2x" aria-hidden="true"></i>'
            . '<div class="flex-fill">' . HtmlUtils::escape($message) . '</div>'
            . '<a class="btn btn-' . ($style === 'info' ? 'primary' : 'warning') . '" href="module=legacy_import&amp;view=list">' . HtmlUtils::escape($texts['MR_IMPORT'] ?? 'Import of a previous site') . '</a>'
            . '</div></section>';
    }

    /**
     * What needs the hotel in its platform calendars: double bookings,
     * calendars no longer read (also when the scheduled task stopped, which
     * sends no e-mail then), calendars the platform has never read.
     */
    private function calendarAlert($adminContext): void
    {
        $texts = $adminContext->texts;
        $hotels = array_keys((new RatesAccess($this->db, RatesAccess::language()))->hotels());
        $state = (new CalendarRepository($this->db))->attention($hotels, Stay::today(), time(), max(3 * Settings::calendarInterval($this->db), 360) * 60);
        $lines = [];
        if ($state['conflicts'] > 0) {
            $lines[] = '<a href="module=booking&amp;view=planning&amp;hotel=' . $state['hotel'] . '&amp;from=' . HtmlUtils::escape(Stay::addDays((string) $state['conflict_from'], -2)) . '" class="fw-semibold text-danger">'
                . HtmlUtils::escape(sprintf($texts[$state['conflicts'] > 1 ? 'MR_ICAL_DASHBOARD_CONFLICTS' : 'MR_ICAL_DASHBOARD_CONFLICT'] ?? '%d stays of a platform share a room with another booking.', $state['conflicts'])) . '</a>';
        }
        if ($state['failing'] > 0) {
            $lines[] = '<a href="module=hotel&amp;view=calendars&amp;hotel=' . $state['hotel'] . '">'
                . HtmlUtils::escape(sprintf($texts[$state['failing'] > 1 ? 'MR_ICAL_DASHBOARD_FAILING' : 'MR_ICAL_DASHBOARD_FAILING_ONE'] ?? '%d platform calendars are no longer read.', $state['failing'])) . '</a>';
        }
        if ($state['unread'] > 0) {
            $lines[] = '<a href="module=hotel&amp;view=calendars&amp;hotel=' . $state['hotel'] . '">'
                . HtmlUtils::escape(sprintf($texts[$state['unread'] > 1 ? 'MR_ICAL_DASHBOARD_UNREAD' : 'MR_ICAL_DASHBOARD_UNREAD_ONE'] ?? '%d platforms have never read your calendar.', $state['unread'])) . '</a>';
        }
        if ($lines === []) {
            return;
        }
        echo '<section class="mt-4"><div class="alert alert-' . ($state['conflicts'] > 0 ? 'danger' : 'warning') . ' d-flex flex-wrap align-items-center gap-3 mb-0">'
            . '<i class="fa-light fa-fw fa-calendar fa-2x" aria-hidden="true"></i>'
            . '<div class="flex-fill"><strong>' . HtmlUtils::escape($texts['MR_ICAL_TITLE_SCREEN'] ?? 'Platform calendars') . '</strong><br>' . implode('<br>', $lines) . '</div>'
            . '</div></section>';
    }

    /**
     * Pending bookings of the hotels the user manages.
     */
    private function pendingBookings($adminContext): int
    {
        $ownerCondition = $adminContext->ownerCondition($this->db, 'pm_booking');
        $statement = $this->db->prepare(
            'SELECT COUNT(*) FROM pm_booking WHERE status = :status' . ($ownerCondition !== '' ? ' AND ' . $ownerCondition : '')
        );

        return $statement !== false && $statement->execute([':status' => BookingStatus::PENDING]) ? (int) $statement->fetchColumn() : 0;
    }

    /**
     * Hotels with an owner that are not published (outside the trash).
     */
    private function ownerDrafts(): int
    {
        $trash = DbUtils::dbTrashExclusion($this->db, 'hotel', 'pm_hotel');
        $statement = $this->db->prepare(
            "SELECT COUNT(DISTINCT id) FROM pm_hotel WHERE checked = 0 AND COALESCE(users, '') <> ''" . ($trash !== '' ? ' AND ' . $trash : '')
        );

        return $statement !== false && $statement->execute() ? (int) $statement->fetchColumn() : 0;
    }

    private function ratesButton($adminContext, string $classes): string
    {
        $title = $adminContext->texts['MR_RATES_CALENDAR'] ?? 'Rates calendar';

        return '<a href="module=rate&amp;view=list" class="' . HtmlUtils::classNames($classes) . '">'
            . '<i class="fa-light fa-fw fa-calendar"></i><span class="d-none d-sm-inline-block"> '
            . HtmlUtils::escape($title) . '</span></a>';
    }
}
