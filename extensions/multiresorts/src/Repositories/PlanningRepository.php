<?php

namespace DevCarl\Extensions\Multiresorts\Repositories;

use PDO;
use DevCarl\Common\Utils\DbUtils;
use DevCarl\Extensions\Multiresorts\Booking\BookingStatus;

/**
 * Reads and moves of the booking planning: the rooms of a hotel one by one,
 * the rooms booked over some days and the closings. Dates are midnight UTC
 * timestamps; the departure is the day after the last night.
 */
final class PlanningRepository
{
    /** @var PDO */
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * Room types of the hotel, in order.
     *
     * @return array<int,array{id:int,title:string,stock:int,unit_names:string,published:bool}>
     */
    public function rooms(int $hotelId, int $lang): array
    {
        $trash = DbUtils::dbTrashExclusion($this->db, 'room', 'r');
        $rooms = [];
        foreach ($this->fetchAll(
            'SELECT r.id, r.title, r.stock, r.unit_names, r.checked FROM pm_room r WHERE r.id_hotel = :hotel AND r.lang = :lang'
            . ($trash !== '' ? ' AND ' . $trash : '') . ' ORDER BY r.`rank`, r.id',
            [':hotel' => $hotelId, ':lang' => $lang]
        ) as $row) {
            $rooms[(int) $row['id']] = [
                'id' => (int) $row['id'],
                'title' => (string) $row['title'],
                'stock' => max(0, (int) $row['stock']),
                'unit_names' => (string) ($row['unit_names'] ?? ''),
                'published' => (int) $row['checked'] === 1
            ];
        }

        return $rooms;
    }

    /**
     * Rooms booked from $first to $last (arrival up to $last, departure from
     * $first), for the bookings holding their rooms.
     *
     * @return array<int,array<string,mixed>> One row per room booked, by arrival.
     */
    public function stays(int $hotelId, string $first, string $last): array
    {
        [$statuses, $params] = self::statusList();

        return $this->fetchAll(
            'SELECT r.id AS line, r.id_room, r.unit, r.room_title, r.adults, r.children_ages,'
            . ' b.id, b.reference, b.status, b.arrival, b.departure, b.firstname, b.lastname, b.company,'
            . ' b.total, b.paid, b.due_now, b.payment_method, b.expires_at, b.id_calendar, c.platform'
            . ' FROM pm_booking_room r JOIN pm_booking b ON b.id = r.id_booking LEFT JOIN pm_room_calendar c ON c.id = b.id_calendar'
            . " WHERE b.id_hotel = :hotel AND b.status IN ($statuses)"
            . ' AND (b.status <> :awaiting OR b.expires_at IS NULL OR b.expires_at > :now)'
            . ' AND b.arrival <= :last AND b.departure >= :first'
            . ' ORDER BY b.arrival, b.id, r.id',
            $params + [':hotel' => $hotelId, ':first' => self::timestamp($first), ':last' => self::timestamp($last)]
        );
    }

    /**
     * Closings of the rooms of the hotel over the days (published ones).
     *
     * @return array<int,array{room:int,start:string,end:string,quantity:int}>
     */
    public function closings(int $hotelId, string $first, string $last): array
    {
        return array_map(static function (array $row) {
            return [
                'room' => (int) $row['id_room'],
                'start' => gmdate('Y-m-d', (int) $row['start_date']),
                'end' => gmdate('Y-m-d', (int) $row['end_date']),
                'quantity' => max(0, (int) $row['quantity'])
            ];
        }, $this->fetchAll(
            'SELECT id_room, start_date, end_date, quantity FROM pm_room_closing WHERE id_hotel = :hotel AND checked = 1'
            . ' AND start_date <= :last AND end_date >= :first',
            [':hotel' => $hotelId, ':first' => self::timestamp($first), ':last' => self::timestamp($last)]
        ));
    }

    /**
     * A room booked, with its booking.
     */
    public function line(int $lineId): ?array
    {
        return $this->fetchAll(
            'SELECT r.id AS line, r.id_room, r.unit, b.id, b.id_hotel, b.status, b.arrival, b.departure, b.id_calendar'
            . ' FROM pm_booking_room r JOIN pm_booking b ON b.id = r.id_booking WHERE r.id = :line',
            [':line' => $lineId]
        )[0] ?? null;
    }

    /**
     * Whether another room booked holds this room over the stay.
     */
    public function unitTaken(int $roomId, int $unit, int $arrival, int $departure, int $exceptLine): bool
    {
        [$statuses, $params] = self::statusList();

        return $this->fetchAll(
            'SELECT 1 FROM pm_booking_room r JOIN pm_booking b ON b.id = r.id_booking'
            . " WHERE r.id_room = :room AND r.unit = :unit AND r.id <> :line AND b.status IN ($statuses)"
            . ' AND (b.status <> :awaiting OR b.expires_at IS NULL OR b.expires_at > :now)'
            . ' AND b.arrival < :departure AND b.departure > :arrival LIMIT 1',
            $params + [':room' => $roomId, ':unit' => $unit, ':line' => $exceptLine, ':arrival' => $arrival, ':departure' => $departure]
        ) !== [];
    }

    public function moveLine(int $lineId, int $unit): void
    {
        $statement = $this->db->prepare('UPDATE pm_booking_room SET unit = :unit WHERE id = :line');
        if ($statement === false || !$statement->execute([':unit' => $unit, ':line' => $lineId])) {
            throw new \RuntimeException('The room could not be moved.');
        }
    }

    /**
     * @return array{0:string,1:array<string,mixed>}
     */
    private static function statusList(): array
    {
        $params = [':awaiting' => BookingStatus::AWAITING_PAYMENT, ':now' => time()];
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

    private function fetchAll(string $sql, array $params): array
    {
        $statement = $this->db->prepare($sql);
        if ($statement === false || !$statement->execute($params)) {
            return [];
        }

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
