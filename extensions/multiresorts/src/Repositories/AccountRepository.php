<?php

namespace DevCarl\Extensions\Multiresorts\Repositories;

use PDO;
use DevCarl\Extensions\Multiresorts\Booking\CustomerDetails;

/**
 * Customer area: the bookings of a signed-in user and the details that fill
 * in their next bookings (pm_customer; the names and the company are those of
 * pm_user).
 */
final class AccountRepository
{
    private const CUSTOMER_FIELDS = ['phone', 'address', 'postcode', 'city', 'country'];

    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * Bookings of a user: made while signed in, or with the e-mail address of
     * the account, which DevCarl CMS has checked. Stays imported from the
     * calendars of the platforms are not the guest's bookings on this site.
     *
     * @return array<int,array<string,mixed>>
     */
    public function bookings(int $userId, string $email, int $limit = 200): array
    {
        if ($userId <= 0) {
            return [];
        }
        $sql = 'SELECT b.id, b.reference, b.token, b.id_hotel, b.status, b.arrival, b.departure, b.nights, b.adults, b.children,'
            . ' b.total, b.paid, b.currency, b.payment_method, b.expires_at, b.add_date,'
            . ' (SELECT COUNT(*) FROM pm_booking_room r WHERE r.id_booking = b.id) AS rooms'
            . ' FROM pm_booking b WHERE b.id_calendar IS NULL AND (b.id_user = :user';
        $params = [':user' => $userId];
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $sql .= ' OR b.email = :email';
            $params[':email'] = $email;
        }
        $sql .= ') ORDER BY b.arrival DESC, b.id DESC LIMIT ' . max(1, $limit);

        $statement = $this->db->prepare($sql);
        if ($statement === false || !$statement->execute($params)) {
            error_log('Multiresorts account bookings query failed.');
            return [];
        }

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Details kept for a user, empty when none.
     *
     * @return array<string,string>
     */
    public function customer(int $userId): array
    {
        $values = array_fill_keys(self::CUSTOMER_FIELDS, '');
        $statement = $this->db->prepare('SELECT phone, address, postcode, city, country FROM pm_customer WHERE id_user = :user');
        if ($userId > 0 && $statement !== false && $statement->execute([':user' => $userId])) {
            $row = $statement->fetch(PDO::FETCH_ASSOC);
            foreach (is_array($row) ? $row : [] as $field => $value) {
                $values[$field] = (string) $value;
            }
        }

        return $values;
    }

    /**
     * Keeps the details of a user (fields of CustomerDetails::ACCOUNT_FIELDS
     * other than the names and the company).
     *
     * @param array<string,string> $values
     */
    public function saveCustomer(int $userId, array $values): bool
    {
        if ($userId <= 0) {
            return false;
        }
        $params = [':user' => $userId, ':edited' => time()];
        foreach (self::CUSTOMER_FIELDS as $field) {
            $params[':' . $field] = mb_substr((string) ($values[$field] ?? ''), 0, CustomerDetails::FIELDS[$field]);
        }
        $statement = $this->db->prepare(
            'INSERT INTO pm_customer (id_user, phone, address, postcode, city, country, edit_date)'
            . ' VALUES (:user, :phone, :address, :postcode, :city, :country, :edited)'
            . ' ON DUPLICATE KEY UPDATE phone = VALUES(phone), address = VALUES(address), postcode = VALUES(postcode),'
            . ' city = VALUES(city), country = VALUES(country), edit_date = VALUES(edit_date)'
        );

        return $statement !== false && $statement->execute($params);
    }

    /**
     * After a booking made while signed in: the details of the account left
     * empty take those of the booking, so that the next one is filled in.
     *
     * @param array<string,string> $booked Values of the booking form.
     */
    public function learn(int $userId, array $booked): bool
    {
        $completed = self::completed($this->customer($userId), $booked);

        return $completed === null || $this->saveCustomer($userId, $completed);
    }

    /**
     * Details kept, with their empty fields taken from a booking; null when
     * nothing changes. A field already kept is never replaced.
     *
     * @param array<string,string> $known
     * @param array<string,string> $booked
     * @return array<string,string>|null
     */
    public static function completed(array $known, array $booked): ?array
    {
        $changed = false;
        foreach (self::CUSTOMER_FIELDS as $field) {
            $value = trim((string) ($booked[$field] ?? ''));
            if (($known[$field] ?? '') === '' && $value !== '') {
                $known[$field] = $value;
                $changed = true;
            }
        }

        return $changed ? $known : null;
    }
}
