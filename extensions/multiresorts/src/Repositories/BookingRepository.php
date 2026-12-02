<?php

namespace DevCarl\Extensions\Multiresorts\Repositories;

use PDO;
use DevCarl\Extensions\Multiresorts\Booking\BookingStatus;

/**
 * Storage of the bookings. A booking is read back by the guest with its
 * reference and a private key, also sent again in the e-mails of the
 * administration.
 */
final class BookingRepository
{
    /** Letters and digits that cannot be mistaken for one another. */
    private const REFERENCE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /** @var PDO */
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * Store a booking with its rooms and taxes in one transaction.
     *
     * @param array<string,mixed> $booking Columns of pm_booking, without id, reference and token.
     * @param array<int,array<string,mixed>> $rooms Columns of pm_booking_room, without id and id_booking.
     * @param array<int,array<string,mixed>> $taxes Columns of pm_booking_tax, without id and id_booking.
     * @param array<int,array<string,mixed>> $services Columns of pm_booking_service, without id and id_booking.
     * @param array<int,array<string,mixed>> $activities Columns of pm_booking_activity, without id and id_booking.
     * @return array{id:int,reference:string,key:string}
     */
    public function create(array $booking, array $rooms, array $taxes, array $services = [], array $activities = []): array
    {
        $key = bin2hex(random_bytes(16));
        $booking['token'] = $key;

        $this->db->beginTransaction();
        try {
            // 32^8 references: a collision is unlikely, the unique key still guards it.
            do {
                $reference = self::newReference();
            } while ($this->fetchOne('SELECT id FROM pm_booking WHERE reference = :reference', [':reference' => $reference]) !== null);
            $id = $this->insert('pm_booking', $booking + ['reference' => $reference]);
            foreach ($rooms as $room) {
                $this->insert('pm_booking_room', $room + ['id_booking' => $id]);
            }
            foreach ($taxes as $tax) {
                $this->insert('pm_booking_tax', $tax + ['id_booking' => $id]);
            }
            foreach ($services as $service) {
                $this->insert('pm_booking_service', $service + ['id_booking' => $id]);
            }
            foreach ($activities as $activity) {
                $this->insert('pm_booking_activity', $activity + ['id_booking' => $id]);
            }
            $this->db->commit();
        } catch (\Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }

        return ['id' => $id, 'reference' => $reference, 'key' => $key];
    }

    /**
     * Replace a booking changed by the hotel: its columns, then all its rooms,
     * taxes, services and activities, in one transaction.
     *
     * @param array<string,mixed> $booking Columns of pm_booking to change.
     */
    public function update(int $id, array $booking, array $rooms, array $taxes, array $services = [], array $activities = []): void
    {
        $this->db->beginTransaction();
        try {
            $columns = array_keys($booking);
            $statement = $this->db->prepare('UPDATE pm_booking SET ' . implode(', ', array_map(static function ($column) {
                return "`{$column}` = :{$column}";
            }, $columns)) . ' WHERE id = :booking_id');
            $params = [':booking_id' => $id];
            foreach ($booking as $column => $value) {
                $params[':' . $column] = $value;
            }
            if ($statement === false || !$statement->execute($params)) {
                throw new \RuntimeException('Unable to write to pm_booking.');
            }
            foreach (['pm_booking_room', 'pm_booking_tax', 'pm_booking_service', 'pm_booking_activity'] as $table) {
                $delete = $this->db->prepare("DELETE FROM {$table} WHERE id_booking = :id");
                if ($delete === false || !$delete->execute([':id' => $id])) {
                    throw new \RuntimeException("Unable to write to {$table}.");
                }
            }
            foreach ($rooms as $room) {
                $this->insert('pm_booking_room', $room + ['id_booking' => $id]);
            }
            foreach ($taxes as $tax) {
                $this->insert('pm_booking_tax', $tax + ['id_booking' => $id]);
            }
            foreach ($services as $service) {
                $this->insert('pm_booking_service', $service + ['id_booking' => $id]);
            }
            foreach ($activities as $activity) {
                $this->insert('pm_booking_activity', $activity + ['id_booking' => $id]);
            }
            $this->db->commit();
        } catch (\Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }
    }

    /**
     * Booking shown to its guest, or null when the reference or the key is wrong.
     */
    public function findForGuest(string $reference, string $key): ?array
    {
        if (!preg_match('/^[A-Z0-9-]{4,20}$/', $reference) || !preg_match('/^[a-f0-9]{32}$/', $key)) {
            return null;
        }
        $booking = $this->fetchOne('SELECT * FROM pm_booking WHERE reference = :reference', [':reference' => $reference]);
        if ($booking === null || !hash_equals((string) $booking['token'], $key)) {
            return null;
        }

        return $this->withLines($booking);
    }

    public function find(int $id): ?array
    {
        $booking = $this->fetchOne('SELECT * FROM pm_booking WHERE id = :id', [':id' => $id]);

        return $booking !== null ? $this->withLines($booking) : null;
    }

    /**
     * Who cancelled a booking: "guest" online, "hotel" from the administration.
     */
    public function markCancelledBy(int $id, string $who): void
    {
        $this->db->prepare('UPDATE pm_booking SET cancelled_by = :who WHERE id = :id')->execute([':who' => mb_substr($who, 0, 10), ':id' => $id]);
    }

    /**
     * Change the status when the transition is allowed.
     */
    public function changeStatus(int $id, string $from, string $to): bool
    {
        if (!in_array($to, BookingStatus::nextStatuses($from), true)) {
            return false;
        }
        // Native prepared statements do not accept a placeholder used twice.
        $params = [':to' => $to, ':edited' => time(), ':id' => $id, ':from' => $from];
        if ($to === BookingStatus::CANCELLED) {
            $params[':cancelled'] = $params[':edited'];
        }
        $statement = $this->db->prepare(
            'UPDATE pm_booking SET status = :to, edit_date = :edited'
            . ($to === BookingStatus::CANCELLED ? ', cancel_date = :cancelled' : '')
            . ' WHERE id = :id AND status = :from'
        );

        return $statement !== false && $statement->execute($params) && $statement->rowCount() === 1;
    }

    /**
     * Rooms (units) of some room types taken by the bookings holding their
     * rooms over a stay (midnight UTC timestamps, departure excluded).
     *
     * @param int[] $roomIds
     * @param int $exceptBooking A booking left out (the one being changed).
     * @return array<int,int[]> Room type => units.
     */
    public function occupiedUnits(array $roomIds, int $arrival, int $departure, int $exceptBooking = 0): array
    {
        $occupied = [];
        if ($roomIds === []) {
            return $occupied;
        }
        $params = [':arrival' => $arrival, ':departure' => $departure, ':awaiting' => BookingStatus::AWAITING_PAYMENT, ':now' => time(), ':except' => $exceptBooking];
        $rooms = [];
        foreach (array_values(array_unique(array_map('intval', $roomIds))) as $index => $roomId) {
            $rooms[] = ':room_' . $index;
            $params[':room_' . $index] = $roomId;
        }
        $statuses = [];
        foreach (BookingStatus::HOLDING_ROOMS as $index => $status) {
            $statuses[] = ':status_' . $index;
            $params[':status_' . $index] = $status;
        }
        foreach ($this->fetchAll(
            'SELECT r.id_room, r.unit FROM pm_booking_room r JOIN pm_booking b ON b.id = r.id_booking'
            . ' WHERE r.id_room IN (' . implode(', ', $rooms) . ') AND r.unit IS NOT NULL AND b.id <> :except'
            . ' AND b.status IN (' . implode(', ', $statuses) . ') AND (b.status <> :awaiting OR b.expires_at IS NULL OR b.expires_at > :now)'
            . ' AND b.arrival < :departure AND b.departure > :arrival',
            $params
        ) as $row) {
            $occupied[(int) $row['id_room']][] = (int) $row['unit'];
        }

        return $occupied;
    }

    /**
     * Accept a request: confirmed, or awaiting its prepayment until $expiresAt.
     */
    public function accept(int $id, string $to, ?int $expiresAt): bool
    {
        if (!in_array($to, [BookingStatus::CONFIRMED, BookingStatus::AWAITING_PAYMENT], true)) {
            return false;
        }
        $statement = $this->db->prepare('UPDATE pm_booking SET status = :to, expires_at = :expires, edit_date = :edited WHERE id = :id AND status = :pending');
        $statement->execute([
            ':to' => $to,
            ':expires' => $to === BookingStatus::AWAITING_PAYMENT ? $expiresAt : null,
            ':edited' => time(),
            ':id' => $id,
            ':pending' => BookingStatus::PENDING
        ]);

        return $statement->rowCount() === 1;
    }

    /**
     * Hold the rooms of a booking awaiting its payment until $expiresAt.
     */
    public function setPaymentDeadline(int $id, ?int $expiresAt): void
    {
        $this->db->prepare('UPDATE pm_booking SET expires_at = :expires WHERE id = :id AND status = :awaiting')
            ->execute([':expires' => $expiresAt, ':id' => $id, ':awaiting' => BookingStatus::AWAITING_PAYMENT]);
    }

    /**
     * Confirm a booking whose prepayment has been paid, once.
     */
    public function confirmPayment(int $id): bool
    {
        $statement = $this->db->prepare('UPDATE pm_booking SET status = :confirmed, expires_at = NULL, edit_date = :edited WHERE id = :id AND status = :awaiting');
        $statement->execute([':confirmed' => BookingStatus::CONFIRMED, ':edited' => time(), ':id' => $id, ':awaiting' => BookingStatus::AWAITING_PAYMENT]);

        return $statement->rowCount() === 1;
    }

    /**
     * Bookings waiting for their payment, not reminded yet, with time left to pay.
     *
     * @return array<int,array>
     */
    public function awaitingReminder(int $now, int $limit = 50): array
    {
        return $this->fetchAll(
            "SELECT * FROM pm_booking WHERE status = :awaiting AND expires_at IS NOT NULL AND expires_at > :now AND reminded_at IS NULL AND email IS NOT NULL AND email <> ''"
            . ' ORDER BY expires_at LIMIT ' . max(1, $limit),
            [':awaiting' => BookingStatus::AWAITING_PAYMENT, ':now' => $now]
        );
    }

    /**
     * Note the reminder of a booking; false when another run noted it first.
     */
    public function markReminded(int $id, int $now): bool
    {
        $statement = $this->db->prepare('UPDATE pm_booking SET reminded_at = :now WHERE id = :id AND reminded_at IS NULL');

        return $statement !== false && $statement->execute([':now' => $now, ':id' => $id]) && $statement->rowCount() === 1;
    }

    /**
     * Bookings still awaiting their payment after their deadline.
     *
     * @return array<int,array>
     */
    public function expiredUnpaid(int $now, int $limit = 50): array
    {
        return $this->fetchAll(
            'SELECT * FROM pm_booking WHERE status = :awaiting AND expires_at IS NOT NULL AND expires_at < :now ORDER BY expires_at LIMIT ' . max(1, $limit),
            [':awaiting' => BookingStatus::AWAITING_PAYMENT, ':now' => $now]
        );
    }

    /**
     * Cancel a booking left unpaid after its deadline, once.
     */
    public function cancelUnpaid(int $id, int $now): bool
    {
        $statement = $this->db->prepare(
            'UPDATE pm_booking SET status = :cancelled, cancel_date = :cancel_date, edit_date = :edited'
            . ' WHERE id = :id AND status = :awaiting AND expires_at IS NOT NULL AND expires_at < :now'
        );
        $statement->execute([
            ':cancelled' => BookingStatus::CANCELLED,
            ':cancel_date' => $now,
            ':edited' => $now,
            ':id' => $id,
            ':awaiting' => BookingStatus::AWAITING_PAYMENT,
            ':now' => $now
        ]);

        return $statement->rowCount() === 1;
    }

    /**
     * Reference such as "K7Q2-M9XD".
     */
    public static function newReference(): string
    {
        $characters = '';
        for ($i = 0; $i < 8; $i++) {
            $characters .= self::REFERENCE_ALPHABET[random_int(0, strlen(self::REFERENCE_ALPHABET) - 1)];
        }

        return substr($characters, 0, 4) . '-' . substr($characters, 4);
    }

    private function withLines(array $booking): array
    {
        $id = (int) $booking['id'];
        $booking['rooms'] = $this->fetchAll('SELECT * FROM pm_booking_room WHERE id_booking = :id ORDER BY id', [':id' => $id]);
        $booking['taxes'] = $this->fetchAll('SELECT * FROM pm_booking_tax WHERE id_booking = :id ORDER BY included DESC, id', [':id' => $id]);
        $booking['services'] = $this->fetchAll('SELECT * FROM pm_booking_service WHERE id_booking = :id ORDER BY mandatory DESC, id', [':id' => $id]);
        $booking['activities'] = $this->fetchAll('SELECT * FROM pm_booking_activity WHERE id_booking = :id ORDER BY date, time, id', [':id' => $id]);
        foreach ($booking['rooms'] as &$room) {
            $room['nights'] = json_decode((string) $room['nights'], true) ?: [];
            $room['children_ages'] = $room['children_ages'] !== null && $room['children_ages'] !== ''
                ? array_map('intval', explode(',', (string) $room['children_ages']))
                : [];
        }
        unset($room);

        return $booking;
    }

    private function insert(string $table, array $values): int
    {
        $columns = array_keys($values);
        $statement = $this->db->prepare(
            "INSERT INTO {$table} (`" . implode('`, `', $columns) . '`) VALUES (:' . implode(', :', $columns) . ')'
        );
        $params = [];
        foreach ($values as $column => $value) {
            $params[':' . $column] = $value;
        }
        if (!$statement->execute($params)) {
            throw new \RuntimeException("Unable to write to {$table}.");
        }

        return (int) $this->db->lastInsertId();
    }

    private function fetchOne(string $sql, array $params): ?array
    {
        return $this->fetchAll($sql, $params)[0] ?? null;
    }

    private function fetchAll(string $sql, array $params): array
    {
        $statement = $this->db->prepare($sql);
        if ($statement === false || !$statement->execute($params)) {
            error_log('Multiresorts booking query failed.');
            return [];
        }

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
