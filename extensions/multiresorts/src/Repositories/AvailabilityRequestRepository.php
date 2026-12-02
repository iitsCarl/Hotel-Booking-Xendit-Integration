<?php

namespace DevCarl\Extensions\Multiresorts\Repositories;

use PDO;
use DevCarl\Extensions\Multiresorts\Booking\AvailabilityRequests;

/**
 * Requests of guests for a stay that cannot be booked
 * (pm_availability_request).
 */
final class AvailabilityRequestRepository
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * @param array<string,mixed> $values Columns of the request.
     */
    public function create(array $values): int
    {
        $statement = $this->db->prepare(
            'INSERT INTO pm_availability_request (id_hotel, lang, arrival, departure, adults, children_ages, firstname, lastname, email, phone, message, status, id_user, add_date)'
            . ' VALUES (:hotel, :lang, :arrival, :departure, :adults, :ages, :firstname, :lastname, :email, :phone, :message, :status, :user, :now)'
        );
        $done = $statement !== false && $statement->execute([
            ':hotel' => (int) $values['id_hotel'],
            ':lang' => (int) $values['lang'],
            ':arrival' => (int) $values['arrival'],
            ':departure' => (int) $values['departure'],
            ':adults' => (int) $values['adults'],
            ':ages' => (string) $values['children_ages'],
            ':firstname' => (string) $values['firstname'],
            ':lastname' => (string) $values['lastname'],
            ':email' => (string) $values['email'],
            ':phone' => (string) $values['phone'],
            ':message' => (string) $values['message'],
            ':status' => AvailabilityRequests::NEW,
            ':user' => $values['id_user'] ?? null,
            ':now' => (int) $values['add_date']
        ]);

        return $done ? (int) $this->db->lastInsertId() : 0;
    }

    public function find(int $id): ?array
    {
        return $this->fetchAll('SELECT * FROM pm_availability_request WHERE id = :id', [':id' => $id])[0] ?? null;
    }

    /**
     * Requests of hotels: the new ones first, the oldest first, then the others,
     * the latest first.
     *
     * @param int[] $hotelIds
     * @return array<int,array<string,mixed>>
     */
    public function forHotels(array $hotelIds, int $limit = 200): array
    {
        [$in, $params] = $this->ids($hotelIds);
        if ($in === '') {
            return [];
        }
        $params[':new'] = AvailabilityRequests::NEW;
        $params[':new_order'] = AvailabilityRequests::NEW;

        return $this->fetchAll(
            "SELECT * FROM pm_availability_request WHERE id_hotel IN ($in)"
            . ' ORDER BY status = :new DESC, CASE WHEN status = :new_order THEN add_date ELSE -add_date END, id DESC LIMIT ' . max(1, $limit),
            $params
        );
    }

    /**
     * @param int[] $hotelIds
     */
    public function countNew(array $hotelIds): int
    {
        [$in, $params] = $this->ids($hotelIds);
        if ($in === '') {
            return 0;
        }
        $params[':new'] = AvailabilityRequests::NEW;
        $statement = $this->db->prepare("SELECT COUNT(*) FROM pm_availability_request WHERE id_hotel IN ($in) AND status = :new");

        return $statement !== false && $statement->execute($params) ? (int) $statement->fetchColumn() : 0;
    }

    public function setStatus(int $id, string $status, int $adminId, int $now, ?int $bookingId = null): bool
    {
        $statement = $this->db->prepare(
            'UPDATE pm_availability_request SET status = :status, id_admin = :admin, answer_date = :answered,'
            . ' id_booking = COALESCE(:booking, id_booking) WHERE id = :id'
        );

        return $statement !== false
            && $statement->execute([':status' => $status, ':admin' => $adminId, ':answered' => $status === AvailabilityRequests::NEW ? null : $now, ':booking' => $bookingId, ':id' => $id])
            && $statement->rowCount() === 1;
    }

    /**
     * @param int[] $ids
     * @return array{0:string,1:array<string,int>}
     */
    private function ids(array $ids): array
    {
        $params = [];
        foreach (array_values(array_unique(array_map('intval', $ids))) as $index => $id) {
            if ($id > 0) {
                $params[':hotel_' . $index] = $id;
            }
        }

        return [implode(', ', array_keys($params)), $params];
    }

    private function fetchAll(string $sql, array $params): array
    {
        $statement = $this->db->prepare($sql);
        if ($statement === false || !$statement->execute($params)) {
            error_log('Multiresorts availability request query failed.');
            return [];
        }

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
