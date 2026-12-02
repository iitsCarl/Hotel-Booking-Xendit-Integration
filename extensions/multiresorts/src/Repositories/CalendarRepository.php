<?php

namespace DevCarl\Extensions\Multiresorts\Repositories;

use PDO;
use DevCarl\Common\Utils\DbUtils;
use DevCarl\Extensions\Multiresorts\Booking\BookingStatus;

/**
 * Calendars shared with the platforms (pm_room_calendar), the events read
 * from their feeds (pm_ical_event) and what the feed of a room shows. Dates
 * are midnight UTC timestamps; the departure is the day after the last night.
 */
final class CalendarRepository
{
    /** Seconds between two records of a platform reading a feed. */
    private const EXPORT_RECORD_DELAY = 300;

    /** @var PDO */
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function findByToken(string $token): ?array
    {
        return $this->fetchAll('SELECT * FROM pm_room_calendar WHERE token = :token', [':token' => $token])[0] ?? null;
    }

    public function find(int $id): ?array
    {
        return $this->fetchAll('SELECT * FROM pm_room_calendar WHERE id = :id', [':id' => $id])[0] ?? null;
    }

    /**
     * Calendars of a hotel, with their stays to come and the platform blocks
     * left out.
     *
     * @return array<int,array<string,mixed>> Id => row, with upcoming and excluded.
     */
    public function hotelCalendars(int $hotelId, string $today): array
    {
        [$statuses, $params] = self::holdingList(false);
        $calendars = [];
        foreach ($this->fetchAll(
            'SELECT c.*,'
            . " (SELECT COUNT(*) FROM pm_booking b WHERE b.id_calendar = c.id AND b.status IN ($statuses) AND b.departure > :today) AS upcoming,"
            . " (SELECT COUNT(*) FROM pm_ical_event e WHERE e.id_calendar = c.id AND e.state = 'excluded' AND e.end_date > :today_events) AS excluded"
            . ' FROM pm_room_calendar c WHERE c.id_hotel = :hotel ORDER BY c.id_room, c.unit, c.id',
            $params + [':today' => self::timestamp($today), ':today_events' => self::timestamp($today), ':hotel' => $hotelId]
        ) as $row) {
            $calendars[(int) $row['id']] = $row;
        }

        return $calendars;
    }

    /**
     * Latest syncs logged for some calendars.
     *
     * @param int[] $calendarIds
     * @return array<int,array<int,array<string,mixed>>> Calendar => rows, newest first.
     */
    public function logs(array $calendarIds, int $perCalendar): array
    {
        $calendarIds = array_values(array_filter(array_map('intval', $calendarIds)));
        if ($calendarIds === []) {
            return [];
        }
        $logs = [];
        foreach ($this->fetchAll(
            'SELECT * FROM pm_room_calendar_log WHERE id_calendar IN (' . implode(', ', $calendarIds) . ') ORDER BY id DESC',
            []
        ) as $row) {
            $calendarId = (int) $row['id_calendar'];
            if (count($logs[$calendarId] ?? []) < $perCalendar) {
                $logs[$calendarId][] = $row;
            }
        }

        return $logs;
    }

    /**
     * Calendar already reading this address, if any.
     */
    public function urlUsedBy(string $url, int $exceptId): ?array
    {
        return $this->fetchAll('SELECT * FROM pm_room_calendar WHERE url = :url AND id <> :id LIMIT 1', [':url' => $url, ':id' => $exceptId])[0] ?? null;
    }

    /**
     * @param array{unit:int,url:string,platform:string,title:string,import_blocks:int,checked:int} $values
     */
    public function create(int $hotelId, int $roomId, array $values, int $now): int
    {
        return $this->insert('pm_room_calendar', [
            'id_hotel' => $hotelId,
            'id_room' => $roomId,
            'unit' => $values['unit'],
            'title' => $values['title'] !== '' ? $values['title'] : null,
            'platform' => $values['platform'],
            'url' => $values['url'] !== '' ? $values['url'] : null,
            'token' => bin2hex(random_bytes(16)),
            'import_blocks' => $values['import_blocks'],
            'checked' => $values['checked'],
            'add_date' => $now,
            'edit_date' => $now
        ]);
    }

    /**
     * Change a calendar; a new address is read from scratch.
     *
     * @param array{unit:int,url:string,platform:string,title:string,import_blocks:int,checked:int} $values
     */
    public function update(array $calendar, array $values, int $now): void
    {
        $url = $values['url'] !== '' ? $values['url'] : null;
        $changed = $url !== $calendar['url'] || $values['import_blocks'] !== (int) $calendar['import_blocks'];
        $this->execute(
            'UPDATE pm_room_calendar SET unit = :unit, title = :title, platform = :platform, url = :url, import_blocks = :blocks, checked = :checked, edit_date = :now'
            . ($changed ? ', etag = NULL, last_modified = NULL, next_sync_at = NULL, fail_count = 0, empty_count = 0' : '')
            . ' WHERE id = :id',
            [':unit' => $values['unit'], ':title' => $values['title'] !== '' ? $values['title'] : null, ':platform' => $values['platform'], ':url' => $url,
                ':blocks' => $values['import_blocks'], ':checked' => $values['checked'], ':now' => $now, ':id' => (int) $calendar['id']]
        );
        if ((int) $values['unit'] !== (int) $calendar['unit']) {
            // The stays imported follow the room of their calendar.
            $this->execute(
                'UPDATE pm_booking_room r JOIN pm_booking b ON b.id = r.id_booking SET r.unit = :unit WHERE b.id_calendar = :calendar',
                [':unit' => $values['unit'], ':calendar' => (int) $calendar['id']]
            );
        }
    }

    /**
     * New private key: the previous address of the feed stops working.
     */
    public function renewToken(int $id, int $now): string
    {
        $token = bin2hex(random_bytes(16));
        $this->execute('UPDATE pm_room_calendar SET token = :token, exported_at = NULL, edit_date = :now WHERE id = :id', [':token' => $token, ':now' => $now, ':id' => $id]);

        return $token;
    }

    /**
     * Remove a calendar. Its stays become bookings of the hotel, or the stays
     * still to come are cancelled; a stay begun is always kept.
     *
     * @return int Stays cancelled.
     */
    public function remove(int $id, bool $keepStays, string $today, int $now): int
    {
        [$statuses, $params] = self::holdingList(false);
        $this->db->beginTransaction();
        try {
            $cancelled = 0;
            if (!$keepStays) {
                $statement = $this->db->prepare(
                    "UPDATE pm_booking SET status = :cancelled, cancel_date = :now, edit_date = :edited WHERE id_calendar = :calendar AND status IN ($statuses) AND arrival > :today"
                );
                if ($statement === false || !$statement->execute($params + [':cancelled' => BookingStatus::CANCELLED, ':now' => $now, ':edited' => $now, ':calendar' => $id, ':today' => self::timestamp($today)])) {
                    throw new \RuntimeException('The stays of the calendar could not be cancelled.');
                }
                $cancelled = $statement->rowCount();
            }
            $this->execute('UPDATE pm_booking SET id_calendar = NULL WHERE id_calendar = :calendar', [':calendar' => $id]);
            $this->execute('DELETE FROM pm_room_calendar WHERE id = :id', [':id' => $id]);
            $this->db->commit();
        } catch (\Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }

        return $cancelled;
    }

    /**
     * Room type of a calendar, in the main language when it has one.
     *
     * @return array{id:int,title:string,stock:int,unit_names:string,hotel:string}|null
     */
    public function room(int $roomId): ?array
    {
        $trash = DbUtils::dbTrashExclusion($this->db, 'room', 'r');
        $row = $this->fetchAll(
            'SELECT r.id, r.title, r.stock, r.unit_names, h.title AS hotel FROM pm_room r'
            . ' LEFT JOIN pm_hotel h ON h.id = r.id_hotel AND h.lang = r.lang'
            . ' WHERE r.id = :room' . ($trash !== '' ? ' AND ' . $trash : '')
            . ' ORDER BY (r.lang = :lang) DESC, r.lang LIMIT 1',
            [':room' => $roomId, ':lang' => $this->mainLanguage()]
        )[0] ?? null;
        if ($row === null) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'title' => (string) $row['title'],
            'stock' => max(0, (int) $row['stock']),
            'unit_names' => (string) ($row['unit_names'] ?? ''),
            'hotel' => (string) ($row['hotel'] ?? '')
        ];
    }

    /**
     * Rooms booked of a room type holding their room over the nights from
     * $from to $until (unpaid bookings until their payment deadline).
     *
     * @return array<int,array{booking:int,line:int,unit:?int,arrival:string,departure:string,calendar:?int,stamp:int}>
     */
    public function stays(int $roomId, string $from, string $until): array
    {
        $params = [
            ':room' => $roomId,
            ':from' => self::timestamp($from),
            ':until' => self::timestamp($until),
            ':awaiting' => BookingStatus::AWAITING_PAYMENT,
            ':now' => time()
        ];
        $names = [];
        foreach (BookingStatus::HOLDING_ROOMS as $index => $status) {
            $names[] = ':status_' . $index;
            $params[':status_' . $index] = $status;
        }

        return array_map(static function (array $row) {
            return [
                'booking' => (int) $row['id'],
                'line' => (int) $row['line'],
                'unit' => $row['unit'] !== null ? (int) $row['unit'] : null,
                'arrival' => gmdate('Y-m-d', (int) $row['arrival']),
                'departure' => gmdate('Y-m-d', (int) $row['departure']),
                'calendar' => $row['id_calendar'] !== null ? (int) $row['id_calendar'] : null,
                'stamp' => (int) ($row['edit_date'] ?: $row['add_date'] ?: $row['arrival'])
            ];
        }, $this->fetchAll(
            'SELECT r.id AS line, r.unit, b.id, b.arrival, b.departure, b.id_calendar, b.add_date, b.edit_date'
            . ' FROM pm_booking_room r JOIN pm_booking b ON b.id = r.id_booking'
            . ' WHERE r.id_room = :room AND b.status IN (' . implode(', ', $names) . ')'
            . ' AND (b.status <> :awaiting OR b.expires_at IS NULL OR b.expires_at > :now)'
            . ' AND b.departure > :from AND b.arrival <= :until ORDER BY b.arrival, r.id',
            $params
        ));
    }

    /**
     * Published closings of a room type over the nights from $from to $until.
     *
     * @return array<int,array{start:string,end:string,quantity:int}> end: last night closed.
     */
    public function closings(int $roomId, string $from, string $until): array
    {
        return array_map(static function (array $row) {
            return [
                'start' => gmdate('Y-m-d', (int) $row['start_date']),
                'end' => gmdate('Y-m-d', (int) $row['end_date']),
                'quantity' => max(0, (int) $row['quantity'])
            ];
        }, $this->fetchAll(
            'SELECT start_date, end_date, quantity FROM pm_room_closing WHERE id_room = :room AND checked = 1'
            . ' AND start_date <= :until AND end_date >= :from',
            [':room' => $roomId, ':from' => self::timestamp($from), ':until' => self::timestamp($until)]
        ));
    }

    /**
     * Note that a platform has read the feed, at most every few minutes.
     */
    public function markExported(int $calendarId, int $now): void
    {
        $statement = $this->db->prepare(
            'UPDATE pm_room_calendar SET exported_at = :now WHERE id = :id AND (exported_at IS NULL OR exported_at < :since)'
        );
        if ($statement !== false) {
            $statement->execute([':now' => $now, ':id' => $calendarId, ':since' => $now - self::EXPORT_RECORD_DELAY]);
        }
    }

    /**
     * Calendar a booking was imported from, with what its platform said of it
     * (summary, link to the reservation on the platform).
     */
    public function origin(int $bookingId): ?array
    {
        return $this->fetchAll(
            'SELECT c.*, e.summary, e.link, e.state FROM pm_booking b JOIN pm_room_calendar c ON c.id = b.id_calendar'
            . ' LEFT JOIN pm_ical_event e ON e.id_booking = b.id AND e.id_calendar = c.id WHERE b.id = :booking LIMIT 1',
            [':booking' => $bookingId]
        )[0] ?? null;
    }

    /**
     * What the hotel adds to a stay of a platform: guest, people, amount to
     * collect and notes. Its dates and room stay the platform's.
     *
     * @param array<string,mixed> $values Columns of pm_booking.
     */
    public function saveGuest(int $bookingId, array $values, int $now): void
    {
        $this->db->beginTransaction();
        try {
            $this->execute(
                'UPDATE pm_booking SET firstname = :firstname, lastname = :lastname, email = :email, phone = :phone, adults = :adults, children = :children,'
                . ' room_amount = :room_amount, total = :total, notes = :notes, edit_date = :now WHERE id = :id AND id_calendar IS NOT NULL',
                [':firstname' => $values['firstname'], ':lastname' => $values['lastname'], ':email' => $values['email'] !== '' ? $values['email'] : null,
                    ':phone' => $values['phone'], ':adults' => $values['adults'], ':children' => $values['children'], ':room_amount' => $values['total'],
                    ':total' => $values['total'], ':notes' => $values['notes'] !== '' ? $values['notes'] : null, ':now' => $now, ':id' => $bookingId]
            );
            $this->execute(
                'UPDATE pm_booking_room r JOIN pm_booking b ON b.id = r.id_booking SET r.adults = :adults, r.amount = :amount, r.total = :total'
                . ' WHERE b.id = :id AND b.id_calendar IS NOT NULL',
                [':adults' => $values['adults'], ':amount' => $values['total'], ':total' => $values['total'], ':id' => $bookingId]
            );
            $this->db->commit();
        } catch (\Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }
    }

    /**
     * The hotel chooses not to block the nights of a stay of a platform (a
     * closing of Booking.com, one of its own bookings sent back): the stay is
     * cancelled here and the next syncs leave the event alone.
     */
    public function ignoreStay(int $bookingId, int $now): bool
    {
        [$statuses, $params] = self::holdingList(false);
        $this->db->beginTransaction();
        try {
            $statement = $this->db->prepare(
                "UPDATE pm_booking SET status = :cancelled, cancel_date = :now, edit_date = :edited WHERE id = :id AND id_calendar IS NOT NULL AND status IN ($statuses)"
            );
            if ($statement === false || !$statement->execute($params + [':cancelled' => BookingStatus::CANCELLED, ':now' => $now, ':edited' => $now, ':id' => $bookingId])) {
                throw new \RuntimeException('The stay could not be released.');
            }
            $done = $statement->rowCount() === 1;
            $this->execute("UPDATE pm_ical_event SET state = 'ignored' WHERE id_booking = :id", [':id' => $bookingId]);
            $this->db->commit();
        } catch (\Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }

        return $done;
    }

    /**
     * Calendars to read now: active, with a feed, due first.
     *
     * @return array<int,array<string,mixed>>
     */
    public function due(int $now, int $limit): array
    {
        return $this->fetchAll(
            "SELECT * FROM pm_room_calendar WHERE checked = 1 AND url IS NOT NULL AND url <> ''"
            . ' AND (next_sync_at IS NULL OR next_sync_at <= :now) ORDER BY COALESCE(next_sync_at, 0), id LIMIT ' . max(1, $limit),
            [':now' => $now]
        );
    }

    /**
     * Events kept for a calendar, with the status and dates of their booking.
     *
     * @return array<int,array{id:int,uid:string,start:string,end:string,kind:string,state:string,booking:?int,booking_status:?string,arrival:?string,departure:?string}>
     */
    public function events(int $calendarId): array
    {
        return array_map(static function (array $row) {
            $booked = $row['booking_status'] !== null;
            return [
                'id' => (int) $row['id'],
                'uid' => (string) $row['uid'],
                'start' => gmdate('Y-m-d', (int) $row['start_date']),
                'end' => gmdate('Y-m-d', (int) $row['end_date']),
                'kind' => (string) $row['kind'],
                'state' => (string) $row['state'],
                'booking' => $booked ? (int) $row['id_booking'] : null,
                'booking_status' => $booked ? (string) $row['booking_status'] : null,
                'arrival' => $booked ? gmdate('Y-m-d', (int) $row['arrival']) : null,
                'departure' => $booked ? gmdate('Y-m-d', (int) $row['departure']) : null
            ];
        }, $this->fetchAll(
            'SELECT e.id, e.uid, e.start_date, e.end_date, e.kind, e.state, e.id_booking, b.status AS booking_status, b.arrival, b.departure'
            . ' FROM pm_ical_event e LEFT JOIN pm_booking b ON b.id = e.id_booking WHERE e.id_calendar = :calendar ORDER BY e.id',
            [':calendar' => $calendarId]
        ));
    }

    /**
     * Owners of a hotel, copied on its bookings.
     */
    public function hotelOwners(int $hotelId): ?string
    {
        $rows = $this->fetchAll('SELECT users FROM pm_hotel WHERE id = :hotel LIMIT 1', [':hotel' => $hotelId]);

        return isset($rows[0]['users']) ? (string) $rows[0]['users'] : null;
    }

    /**
     * Book the nights of an event on the room of its calendar, and keep the
     * event with its booking, in one transaction.
     *
     * @param array<string,mixed> $calendar Row of pm_room_calendar.
     * @param array<string,mixed> $event Event of a SyncPlan.
     * @return int Booking created.
     */
    public function createStay(array $calendar, string $roomTitle, array $event, string $source, int $lang, ?string $owners, int $now): int
    {
        $arrival = self::timestamp($event['start']);
        $departure = self::timestamp($event['end']);
        $this->db->beginTransaction();
        try {
            do {
                $reference = BookingRepository::newReference();
            } while ($this->fetchAll('SELECT id FROM pm_booking WHERE reference = :reference', [':reference' => $reference]) !== []);
            $bookingId = $this->insert('pm_booking', [
                'reference' => $reference,
                'token' => bin2hex(random_bytes(16)),
                'id_hotel' => (int) $calendar['id_hotel'],
                'users' => $owners,
                'lang' => $lang,
                'status' => BookingStatus::CONFIRMED,
                'source' => $source,
                'id_calendar' => (int) $calendar['id'],
                'arrival' => $arrival,
                'departure' => $departure,
                'nights' => (int) round(($departure - $arrival) / 86400),
                'currency' => defined('PMS_DEFAULT_CURRENCY_CODE') ? substr((string) PMS_DEFAULT_CURRENCY_CODE, 0, 3) : '',
                'add_date' => $now,
                'edit_date' => $now
            ]);
            $this->insert('pm_booking_room', [
                'id_booking' => $bookingId,
                'id_room' => (int) $calendar['id_room'],
                'unit' => (int) $calendar['unit'],
                'room_title' => mb_substr($roomTitle, 0, 250)
            ]);
            $event['booking'] = $bookingId;
            $this->saveEvent((int) $calendar['id'], $event, $now);
            $this->db->commit();
        } catch (\Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }

        return $bookingId;
    }

    /**
     * Move a booking of the calendar to the new dates of its event.
     */
    public function moveStay(int $bookingId, int $calendarId, array $event, int $now): void
    {
        $arrival = self::timestamp($event['start']);
        $departure = self::timestamp($event['end']);
        $this->db->beginTransaction();
        try {
            $this->execute(
                'UPDATE pm_booking SET arrival = :arrival, departure = :departure, nights = :nights, edit_date = :now WHERE id = :id AND id_calendar = :calendar',
                [':arrival' => $arrival, ':departure' => $departure, ':nights' => (int) round(($departure - $arrival) / 86400), ':now' => $now, ':id' => $bookingId, ':calendar' => $calendarId]
            );
            $this->saveEvent($calendarId, $event, $now);
            $this->db->commit();
        } catch (\Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }
    }

    /**
     * Cancel a booking of the calendar (never one of the hotel), and keep the
     * state of its event.
     */
    public function cancelStay(int $bookingId, int $calendarId, array $event, int $now): void
    {
        [$statuses, $params] = self::holdingList(false);
        $this->db->beginTransaction();
        try {
            $this->execute(
                "UPDATE pm_booking SET status = :cancelled, cancel_date = :now, edit_date = :edited WHERE id = :id AND id_calendar = :calendar AND status IN ($statuses)",
                $params + [':cancelled' => BookingStatus::CANCELLED, ':now' => $now, ':edited' => $now, ':id' => $bookingId, ':calendar' => $calendarId]
            );
            $this->saveEvent($calendarId, $event, $now);
            $this->db->commit();
        } catch (\Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }
    }

    /**
     * Keep an event as last read (or its state only, when gone from the feed).
     *
     * @param array<string,mixed> $event Event of a SyncPlan.
     */
    public function saveEvent(int $calendarId, array $event, int $now): void
    {
        if ($event['id'] !== null && !$event['seen']) {
            $this->execute('UPDATE pm_ical_event SET state = :state WHERE id = :id AND id_calendar = :calendar', [
                ':state' => $event['state'], ':id' => (int) $event['id'], ':calendar' => $calendarId
            ]);
            return;
        }
        $values = [
            ':uid' => $event['uid'],
            ':start' => self::timestamp($event['start']),
            ':end' => self::timestamp($event['end']),
            ':summary' => mb_substr($event['summary'], 0, 255),
            ':description' => $event['description'],
            ':link' => $event['link'],
            ':kind' => $event['kind'],
            ':state' => $event['state'],
            ':booking' => $event['booking'],
            ':seen' => $now
        ];
        if ($event['id'] !== null) {
            $this->execute(
                'UPDATE pm_ical_event SET uid = :uid, start_date = :start, end_date = :end, summary = :summary, description = :description, link = :link,'
                . ' kind = :kind, state = :state, id_booking = :booking, last_seen = :seen WHERE id = :id AND id_calendar = :calendar',
                $values + [':id' => (int) $event['id'], ':calendar' => $calendarId]
            );
            return;
        }
        $this->execute(
            'INSERT INTO pm_ical_event (id_calendar, uid, start_date, end_date, summary, description, link, kind, state, id_booking, first_seen, last_seen)'
            . ' VALUES (:calendar, :uid, :start, :end, :summary, :description, :link, :kind, :state, :booking, :first, :seen)',
            $values + [':calendar' => $calendarId, ':first' => $now]
        );
    }

    /**
     * Rooms booked on a room over some nights, but for one booking.
     *
     * @return array<int,array{line:int,booking:int,reference:string,calendar:?int,arrival:string,departure:string}>
     */
    public function overlapping(int $roomId, int $unit, string $arrival, string $departure, int $exceptBooking): array
    {
        [$statuses, $params] = self::holdingList();

        return array_map(static function (array $row) {
            return [
                'line' => (int) $row['line'],
                'booking' => (int) $row['id'],
                'reference' => (string) $row['reference'],
                'calendar' => $row['id_calendar'] !== null ? (int) $row['id_calendar'] : null,
                'arrival' => gmdate('Y-m-d', (int) $row['arrival']),
                'departure' => gmdate('Y-m-d', (int) $row['departure'])
            ];
        }, $this->fetchAll(
            'SELECT r.id AS line, b.id, b.reference, b.id_calendar, b.arrival, b.departure FROM pm_booking_room r JOIN pm_booking b ON b.id = r.id_booking'
            . " WHERE r.id_room = :room AND r.unit = :unit AND b.id <> :except AND b.status IN ($statuses)"
            . ' AND (b.status <> :awaiting OR b.expires_at IS NULL OR b.expires_at > :now)'
            . ' AND b.arrival < :departure AND b.departure > :arrival ORDER BY b.arrival',
            $params + [':room' => $roomId, ':unit' => $unit, ':except' => $exceptBooking, ':arrival' => self::timestamp($arrival), ':departure' => self::timestamp($departure)]
        ));
    }

    /**
     * Result of a sync that could read the feed.
     */
    public function syncDone(int $calendarId, int $now, int $next, string $etag, string $lastModified, int $emptyCount): void
    {
        $this->execute(
            "UPDATE pm_room_calendar SET last_sync_at = :now, last_success_at = :success, last_status = 'ok', last_error = NULL, fail_count = 0, alert_sent_at = NULL,"
            . ' empty_count = :empty, etag = :etag, last_modified = :modified, next_sync_at = :next WHERE id = :id',
            [':now' => $now, ':success' => $now, ':empty' => $emptyCount, ':etag' => $etag !== '' ? $etag : null,
                ':modified' => $lastModified !== '' ? $lastModified : null, ':next' => $next, ':id' => $calendarId]
        );
    }

    /**
     * The hotel has been told that the calendar is no longer read.
     */
    public function alerted(int $calendarId, int $now): void
    {
        $this->execute('UPDATE pm_room_calendar SET alert_sent_at = :now WHERE id = :id', [':now' => $now, ':id' => $calendarId]);
    }

    public function reference(int $bookingId): string
    {
        return (string) ($this->fetchAll('SELECT reference FROM pm_booking WHERE id = :id', [':id' => $bookingId])[0]['reference'] ?? '');
    }

    /**
     * What needs the hotel in the calendars of some hotels: stays sharing a
     * room (a stay of a platform on one side at least), calendars no longer
     * read, and calendars the platform has never read.
     *
     * @param int[] $hotelIds
     * @param int $late Seconds without a read after which a calendar is late.
     * @return array{conflicts:int,conflict_from:?string,failing:int,unread:int,hotel:int}
     */
    public function attention(array $hotelIds, string $today, int $now, int $late): array
    {
        $result = ['conflicts' => 0, 'conflict_from' => null, 'failing' => 0, 'unread' => 0, 'hotel' => 0];
        $hotelIds = array_values(array_filter(array_map('intval', $hotelIds)));
        if ($hotelIds === []) {
            return $result;
        }
        $hotels = implode(', ', $hotelIds);
        [$statuses, $params] = self::holdingList();
        [$others, $otherParams] = self::holdingList(false);
        $otherParams = array_combine(array_map(static function (string $name) {
            return str_replace(':status_', ':other_', $name);
        }, array_keys($otherParams)), $otherParams);
        $others = str_replace(':status_', ':other_', $others);

        $conflicts = $this->fetchAll(
            'SELECT b.id_hotel, b.arrival FROM pm_booking b JOIN pm_booking_room r ON r.id_booking = b.id'
            . " WHERE b.id_calendar IS NOT NULL AND b.id_hotel IN ($hotels) AND b.status IN ($statuses) AND b.departure > :today"
            . ' AND (b.status <> :awaiting OR b.expires_at IS NULL OR b.expires_at > :now)'
            . ' AND EXISTS (SELECT 1 FROM pm_booking_room r2 JOIN pm_booking b2 ON b2.id = r2.id_booking'
            . "   WHERE r2.id_room = r.id_room AND r2.unit = r.unit AND b2.id <> b.id AND b2.status IN ($others)"
            . '   AND b2.arrival < b.departure AND b2.departure > b.arrival)'
            . ' ORDER BY b.arrival',
            $params + $otherParams + [':today' => self::timestamp($today)]
        );
        if ($conflicts !== []) {
            $result['conflicts'] = count($conflicts);
            $result['conflict_from'] = gmdate('Y-m-d', (int) $conflicts[0]['arrival']);
            $result['hotel'] = (int) $conflicts[0]['id_hotel'];
        }

        foreach ($this->fetchAll(
            "SELECT id_hotel, (url IS NOT NULL AND url <> '' AND checked = 1 AND COALESCE(last_success_at, add_date) < :late) AS failing,"
            . ' (exported_at IS NULL AND checked = 1 AND add_date < :day) AS unread'
            . " FROM pm_room_calendar WHERE id_hotel IN ($hotels)",
            [':late' => $now - $late, ':day' => $now - 86400]
        ) as $row) {
            $result['failing'] += (int) $row['failing'];
            $result['unread'] += (int) $row['unread'];
            if ($result['hotel'] === 0 && ((int) $row['failing'] || (int) $row['unread'])) {
                $result['hotel'] = (int) $row['id_hotel'];
            }
        }

        return $result;
    }

    public function syncFailed(int $calendarId, int $now, int $next, string $reason): void
    {
        $this->execute(
            "UPDATE pm_room_calendar SET last_sync_at = :now, last_status = 'error', last_error = :reason, fail_count = fail_count + 1, next_sync_at = :next WHERE id = :id",
            [':now' => $now, ':reason' => mb_substr($reason, 0, 255), ':next' => $next, ':id' => $calendarId]
        );
    }

    /**
     * Log a sync, keeping the latest ones of the calendar.
     *
     * @param array{events:int,created:int,updated:int,cancelled:int,conflicts:int} $counts
     */
    public function log(int $calendarId, int $now, string $status, array $counts, string $message, int $keep): void
    {
        $this->execute(
            'INSERT INTO pm_room_calendar_log (id_calendar, run_at, status, events, created, updated, cancelled, conflicts, message)'
            . ' VALUES (:calendar, :now, :status, :events, :created, :updated, :cancelled, :conflicts, :message)',
            [':calendar' => $calendarId, ':now' => $now, ':status' => $status, ':events' => $counts['events'], ':created' => $counts['created'],
                ':updated' => $counts['updated'], ':cancelled' => $counts['cancelled'], ':conflicts' => $counts['conflicts'], ':message' => mb_substr($message, 0, 255)]
        );
        $rows = $this->fetchAll('SELECT id FROM pm_room_calendar_log WHERE id_calendar = :calendar ORDER BY id DESC LIMIT 1 OFFSET ' . max(1, $keep), [':calendar' => $calendarId]);
        if ($rows !== []) {
            $this->execute('DELETE FROM pm_room_calendar_log WHERE id_calendar = :calendar AND id <= :last', [':calendar' => $calendarId, ':last' => (int) $rows[0]['id']]);
        }
    }

    /**
     * Main language of the site, also outside of a page (system routes).
     */
    public function mainLanguage(): int
    {
        if (defined('PMS_DEFAULT_LANG')) {
            return (int) PMS_DEFAULT_LANG;
        }
        $statement = $this->db->query('SELECT id FROM pm_lang ORDER BY main DESC, `rank`, id LIMIT 1');

        return $statement !== false ? (int) $statement->fetchColumn() : 1;
    }

    /**
     * Statuses holding their rooms, as parameters, with :awaiting and :now
     * for the payment deadline when asked.
     *
     * @return array{0:string,1:array<string,mixed>}
     */
    private static function holdingList(bool $deadline = true): array
    {
        $params = $deadline ? [':awaiting' => BookingStatus::AWAITING_PAYMENT, ':now' => time()] : [];
        $names = [];
        foreach (BookingStatus::HOLDING_ROOMS as $index => $status) {
            $names[] = ':status_' . $index;
            $params[':status_' . $index] = $status;
        }

        return [implode(', ', $names), $params];
    }

    private static function timestamp(string $date): int
    {
        return gmmktime(0, 0, 0, (int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
    }

    private function insert(string $table, array $values): int
    {
        $columns = array_keys($values);
        $statement = $this->db->prepare(
            'INSERT INTO ' . $table . ' (`' . implode('`, `', $columns) . '`) VALUES (:' . implode(', :', $columns) . ')'
        );
        $params = [];
        foreach ($values as $column => $value) {
            $params[':' . $column] = $value;
        }
        if ($statement === false || !$statement->execute($params)) {
            throw new \RuntimeException('The row could not be saved in ' . $table . '.');
        }

        return (int) $this->db->lastInsertId();
    }

    private function execute(string $sql, array $params): void
    {
        $statement = $this->db->prepare($sql);
        if ($statement === false || !$statement->execute($params)) {
            throw new \RuntimeException('The calendar could not be saved.');
        }
    }

    private function fetchAll(string $sql, array $params): array
    {
        $statement = $this->db->prepare($sql);
        if ($statement === false || !$statement->execute($params)) {
            return [];
        }

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
