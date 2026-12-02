<?php

namespace DevCarl\Extensions\Multiresorts\Calendars;

use DevCarl\Extensions\Multiresorts\Booking\RoomUnits;
use DevCarl\Extensions\Multiresorts\Controllers\CalendarFeed;
use DevCarl\Extensions\Multiresorts\Pricing\Stay;
use DevCarl\Extensions\Multiresorts\Repositories\CalendarRepository;
use DevCarl\Extensions\Multiresorts\Repositories\PlanningRepository;

/**
 * Reads the feed of a platform and applies it to the room of its calendar,
 * under the lock the booking funnel takes on the hotel, so that a stay
 * imported and a booking made at the same time cannot take the same night
 * unseen.
 *
 * A stay imported takes the room of its calendar: it is that room on the
 * platform. A booking of the hotel already on this room is moved to a free
 * room of the same type when its guest has not arrived yet; otherwise both
 * stay on the room, which the planning shows as a conflict. Nothing is
 * refused nor cancelled for it: the stay is booked on the platform.
 */
final class CalendarImporter
{
    private const LOG_KEEP = 50;
    private const LOCK_TIMEOUT = 10;
    /** Seconds without a read before the hotel is told: the platforms themselves read every 2 to 3 hours. */
    private const ALERT_AFTER = 21600;

    /** @var mixed */
    private $db;
    /** @var CalendarRepository */
    private $calendars;
    /** @var FeedFetcher */
    private $fetcher;

    public function __construct($db, ?FeedFetcher $fetcher = null)
    {
        $this->db = $db;
        $this->calendars = new CalendarRepository($db);
        $this->fetcher = $fetcher ?? new FeedFetcher();
    }

    /**
     * Sync one calendar now; the next sync is due $minutes later.
     *
     * @param array<string,mixed> $calendar Row of pm_room_calendar.
     * @return array{status:string,reason:string,events:int,created:int,updated:int,cancelled:int,conflicts:int,moved:string[]}
     */
    public function sync(array $calendar, int $minutes): array
    {
        $now = time();
        $next = $now + max(15, $minutes) * 60;
        $calendarId = (int) $calendar['id'];
        $result = ['status' => 'ok', 'reason' => '', 'events' => 0, 'created' => 0, 'updated' => 0, 'cancelled' => 0, 'conflicts' => 0, 'moved' => [], 'conflict_list' => []];
        $room = null;

        try {
            $room = $this->calendars->room((int) $calendar['id_room']);
            if ($room === null) {
                throw new CalendarException(CalendarException::ROOM, 'The room of the calendar no longer exists.');
            }
            $url = (string) $calendar['url'];
            if (CalendarInput::isOwnFeed($url, CalendarFeed::domain())) {
                throw new CalendarException(CalendarException::OWN_FEED, 'The address is the feed of this site.');
            }
            $response = $this->fetcher->fetch($url, (string) ($calendar['etag'] ?? ''), (string) ($calendar['last_modified'] ?? ''));
            if ($response['status'] === 304) {
                $this->calendars->syncDone($calendarId, $now, $next, (string) ($calendar['etag'] ?? ''), (string) ($calendar['last_modified'] ?? ''), (int) $calendar['empty_count']);
                $result['status'] = 'unchanged';
                return $result;
            }

            $today = Stay::today();
            $feed = (new IcalReader(date_default_timezone_get()))->read($response['body'], $today, Stay::addDays($today, CalendarFeed::HORIZON_DAYS));
            $result['events'] = count($feed->events);

            $hotelId = (int) $calendar['id_hotel'];
            if (!$this->lock($hotelId)) {
                throw new CalendarException(CalendarException::BUSY, 'The hotel is being booked; the calendar is read again later.');
            }
            try {
                // The known events are read under the lock: two reads of the same calendar at
                // once (the task and the button "Read now") must not create a stay twice.
                $current = $this->calendars->find($calendarId) ?? $calendar;
                $plan = CalendarSync::plan(
                    $feed->events,
                    $this->calendars->events($calendarId),
                    (string) $current['platform'],
                    (int) $current['import_blocks'] === 1,
                    CalendarFeed::domain(),
                    $today,
                    (int) $current['empty_count']
                );
                $this->apply($current, $room, $plan, $today, $now, $result);
                $this->calendars->syncDone($calendarId, $now, $next, $response['etag'], $response['last_modified'], $plan->emptyCount);
            } finally {
                $this->unlock($hotelId);
            }
            if ($plan->held) {
                $result['status'] = 'held';
            }
            if ($plan->changes() || $result['conflicts'] > 0) {
                $this->calendars->log($calendarId, $now, $result['status'], $result, implode(' ', $result['moved']), self::LOG_KEEP);
            }
            // A double booking needs the hotel at once: it is told the first time a sync finds it.
            if ($result['conflict_list'] !== []) {
                (new CalendarMailer($this->db))->conflicts($calendar, self::roomLabel($room, (int) $calendar['unit']), $result['conflict_list']);
            }
        } catch (CalendarException $exception) {
            $result['status'] = 'error';
            $result['reason'] = $exception->reason;
            $this->failed($calendar, $room, $now, $next, $exception->reason, $exception->getMessage(), $result);
        } catch (\Throwable $exception) {
            error_log('Multiresorts calendar ' . $calendarId . ': ' . $exception->getMessage());
            $result['status'] = 'error';
            $result['reason'] = 'internal';
            $this->failed($calendar, $room, $now, $next, 'internal', 'The calendar could not be saved.', $result);
        }

        return $result;
    }

    /**
     * Room type and room of a calendar, as the hotel names them.
     */
    private static function roomLabel(?array $room, int $unit): string
    {
        if ($room === null) {
            return '#' . $unit;
        }

        return $room['title'] . ' · ' . (RoomUnits::names($room['stock'], $room['unit_names'])[$unit] ?? '#' . $unit);
    }

    /**
     * @param array{id:int,title:string,stock:int,unit_names:string,hotel:string} $room
     * @param array<string,mixed> $result Counts, completed.
     */
    private function apply(array $calendar, array $room, SyncPlan $plan, string $today, int $now, array &$result): void
    {
        $calendarId = (int) $calendar['id'];
        $platform = (string) $calendar['platform'];
        $source = $platform === CalendarPlatform::OTHER ? 'ical' : $platform;
        $lang = $this->calendars->mainLanguage();
        $owners = $this->calendars->hotelOwners((int) $calendar['id_hotel']);

        foreach ($plan->events as $event) {
            switch ($event['action']) {
                case CalendarSync::CREATE:
                    $event['booking'] = $this->calendars->createStay($calendar, $room['title'], $event, $source, $lang, $owners, $now);
                    $result['created']++;
                    $this->place($calendar, $room, $event, $today, $result);
                    break;
                case CalendarSync::MOVE:
                    $this->calendars->moveStay((int) $event['booking'], $calendarId, $event, $now);
                    $result['updated']++;
                    $this->place($calendar, $room, $event, $today, $result);
                    break;
                case CalendarSync::CANCEL:
                    $this->calendars->cancelStay((int) $event['booking'], $calendarId, $event, $now);
                    $result['cancelled']++;
                    break;
                default:
                    $this->calendars->saveEvent($calendarId, $event, $now);
            }
        }
    }

    /**
     * Free the room of a stay imported: the bookings of the hotel on it whose
     * guest has not arrived move to a free room of the type; the others are
     * conflicts.
     *
     * @param array<string,mixed> $result
     */
    private function place(array $calendar, array $room, array $event, string $today, array &$result): void
    {
        $unit = (int) $calendar['unit'];
        $names = RoomUnits::names($room['stock'], $room['unit_names']);
        $planning = new PlanningRepository($this->db);
        foreach ($this->calendars->overlapping($room['id'], $unit, $event['start'], $event['end'], (int) $event['booking']) as $other) {
            $target = null;
            if ($other['calendar'] === null && $other['arrival'] > $today) {
                $arrival = self::timestamp($other['arrival']);
                $departure = self::timestamp($other['departure']);
                for ($candidate = 1; $candidate <= $room['stock']; $candidate++) {
                    if ($candidate !== $unit && !$planning->unitTaken($room['id'], $candidate, $arrival, $departure, $other['line'])) {
                        $target = $candidate;
                        break;
                    }
                }
            }
            if ($target === null) {
                $result['conflicts']++;
                $result['conflict_list'][] = [
                    'start' => max($event['start'], $other['arrival']),
                    'end' => min($event['end'], $other['departure']),
                    'bookings' => [$this->calendars->reference((int) $event['booking']), $other['reference']]
                ];
                continue;
            }
            $planning->moveLine($other['line'], $target);
            $result['moved'][] = $other['reference'] . ' (' . ($names[$unit] ?? '#' . $unit) . ' → ' . ($names[$target] ?? '#' . $target) . ')';
        }
    }

    /**
     * A failed sync, and the e-mail to the hotel once the calendar has not
     * been read for hours: its new stays no longer close the room.
     *
     * @param array<string,mixed> $result
     */
    private function failed(array $calendar, ?array $room, int $now, int $next, string $reason, string $message, array $result): void
    {
        $calendarId = (int) $calendar['id'];
        try {
            $this->calendars->syncFailed($calendarId, $now, $next, $reason);
            $this->calendars->log($calendarId, $now, 'error', $result, $message, self::LOG_KEEP);
            $since = (int) ($calendar['last_success_at'] ?: $calendar['add_date']);
            if ($calendar['alert_sent_at'] === null && $since > 0 && $now - $since >= self::ALERT_AFTER) {
                (new CalendarMailer($this->db))->failing($calendar, self::roomLabel($room, (int) $calendar['unit']), $since);
                $this->calendars->alerted($calendarId, $now);
            }
        } catch (\Throwable $exception) {
            error_log('Multiresorts calendar ' . $calendarId . ': ' . $exception->getMessage());
        }
    }

    /**
     * Named lock of the booking funnel (BookingService), per database and hotel.
     */
    private function lock(int $hotelId): bool
    {
        $statement = $this->db->prepare('SELECT GET_LOCK(CONCAT(DATABASE(), \'.mr_booking.\', :hotel), :timeout)');

        return $statement !== false
            && $statement->execute([':hotel' => $hotelId, ':timeout' => self::LOCK_TIMEOUT])
            && (int) $statement->fetchColumn() === 1;
    }

    private function unlock(int $hotelId): void
    {
        $statement = $this->db->prepare('SELECT RELEASE_LOCK(CONCAT(DATABASE(), \'.mr_booking.\', :hotel))');
        if ($statement !== false) {
            $statement->execute([':hotel' => $hotelId]);
        }
    }

    private static function timestamp(string $date): int
    {
        return gmmktime(0, 0, 0, (int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
    }
}
