<?php

namespace DevCarl\Extensions\Multiresorts\Calendars;

use DevCarl\Extensions\Multiresorts\Repositories\CalendarRepository;
use DevCarl\Extensions\Multiresorts\Settings;

/**
 * Scheduled task reading the platform calendars that are due. The tasks of
 * the core run one after the other, so a pass stops after 40 seconds and
 * leaves the rest to the next one: a slow platform must not delay the
 * cancellation of unpaid bookings.
 */
final class CalendarTasks
{
    public const NAME = 'mr_ical_sync';
    public const INTERVAL = 5;
    private const BUDGET_SECONDS = 40;
    private const BATCH = 30;

    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function sync(): void
    {
        $started = microtime(true);
        $minutes = Settings::calendarInterval($this->db);
        $importer = new CalendarImporter($this->db);
        foreach ((new CalendarRepository($this->db))->due(time(), self::BATCH) as $calendar) {
            if (microtime(true) - $started > self::BUDGET_SECONDS) {
                break;
            }
            $importer->sync($calendar, $minutes);
        }
    }
}
