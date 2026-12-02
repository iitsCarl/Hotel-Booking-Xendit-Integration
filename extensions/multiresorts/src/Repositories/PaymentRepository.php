<?php

namespace DevCarl\Extensions\Multiresorts\Repositories;

use PDO;

/**
 * Payments of the bookings (pm_booking_payment): attempts on a payment page,
 * paid online or recorded by the hotel. The booking keeps their sum (paid).
 */
final class PaymentRepository
{
    public const PENDING = 'pending';
    public const PAID = 'paid';
    public const FAILED = 'failed';
    public const CANCELLED = 'cancelled';
    /** A payment given back to the guest (online cancellation): no longer counted as paid. */
    public const REFUNDED = 'refunded';

    /** @var PDO */
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * @param int $amount In cents.
     */
    public function create(int $bookingId, string $method, string $status, int $amount, string $currency, string $note = '', ?int $userId = null, ?int $paidDate = null): int
    {
        $statement = $this->db->prepare(
            'INSERT INTO pm_booking_payment (id_booking, method, status, amount, currency, note, add_date, paid_date, id_user)'
            . ' VALUES (:booking, :method, :status, :amount, :currency, :note, :added, :paid, :user)'
        );
        $statement->execute([
            ':booking' => $bookingId,
            ':method' => $method,
            ':status' => $status,
            ':amount' => self::decimal($amount),
            ':currency' => substr($currency, 0, 3),
            ':note' => mb_substr($note, 0, 250),
            ':added' => time(),
            ':paid' => $status === self::PAID ? ($paidDate ?? time()) : null,
            ':user' => $userId
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function setProviderRef(int $id, string $reference): void
    {
        $this->db->prepare('UPDATE pm_booking_payment SET provider_ref = :reference WHERE id = :id')
            ->execute([':reference' => mb_substr($reference, 0, 191), ':id' => $id]);
    }

    public function find(int $id): ?array
    {
        return $this->fetchOne('SELECT * FROM pm_booking_payment WHERE id = :id', [':id' => $id]);
    }

    public function findByProvider(string $method, string $reference): ?array
    {
        return $this->fetchOne('SELECT * FROM pm_booking_payment WHERE method = :method AND provider_ref = :reference', [':method' => $method, ':reference' => $reference]);
    }

    /**
     * Mark a pending attempt as paid, once: false when it already was.
     */
    public function markPaid(int $id, string $transaction, int $amount): bool
    {
        $statement = $this->db->prepare(
            'UPDATE pm_booking_payment SET status = :paid, transaction_ref = :transaction, amount = :amount, paid_date = :date'
            . ' WHERE id = :id AND status IN (:pending, :cancelled)'
        );
        $statement->execute([
            ':paid' => self::PAID,
            ':transaction' => mb_substr($transaction, 0, 191),
            ':amount' => self::decimal($amount),
            ':date' => time(),
            ':id' => $id,
            ':pending' => self::PENDING,
            ':cancelled' => self::CANCELLED
        ]);

        return $statement->rowCount() === 1;
    }

    /**
     * Mark a payment as refunded, once: false when it was not paid.
     */
    public function markRefunded(int $id, string $refund): bool
    {
        $statement = $this->db->prepare('UPDATE pm_booking_payment SET status = :refunded, note = :note WHERE id = :id AND status = :paid');
        $statement->execute([':refunded' => self::REFUNDED, ':note' => mb_substr('Refund ' . $refund, 0, 250), ':id' => $id, ':paid' => self::PAID]);

        return $statement->rowCount() === 1;
    }

    /**
     * End a pending attempt (page left, expired, refused).
     */
    public function close(int $id, string $status, string $note = ''): void
    {
        $this->db->prepare('UPDATE pm_booking_payment SET status = :status, note = :note WHERE id = :id AND status = :pending')
            ->execute([':status' => $status, ':note' => mb_substr($note, 0, 250), ':id' => $id, ':pending' => self::PENDING]);
    }

    /**
     * Payments of a booking, the latest last.
     *
     * @return array<int,array>
     */
    public function forBooking(int $bookingId): array
    {
        $statement = $this->db->prepare('SELECT * FROM pm_booking_payment WHERE id_booking = :booking ORDER BY id');
        $statement->execute([':booking' => $bookingId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Delete a payment recorded by mistake; online payments are kept.
     */
    public function deleteRecorded(int $id, int $bookingId): bool
    {
        $statement = $this->db->prepare('DELETE FROM pm_booking_payment WHERE id = :id AND id_booking = :booking AND provider_ref IS NULL');
        $statement->execute([':id' => $id, ':booking' => $bookingId]);

        return $statement->rowCount() === 1;
    }

    /**
     * Sum of the payments into pm_booking.paid; the new sum in cents.
     */
    public function refreshPaid(int $bookingId): int
    {
        $statement = $this->db->prepare('SELECT COALESCE(SUM(amount), 0) FROM pm_booking_payment WHERE id_booking = :booking AND status = :paid');
        $statement->execute([':booking' => $bookingId, ':paid' => self::PAID]);
        $paid = (int) round(((float) $statement->fetchColumn()) * 100);
        $this->db->prepare('UPDATE pm_booking SET paid = :paid, edit_date = :edited WHERE id = :id')
            ->execute([':paid' => self::decimal($paid), ':edited' => time(), ':id' => $bookingId]);

        return $paid;
    }

    private function fetchOne(string $sql, array $params): ?array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    private static function decimal(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
