<?php

namespace DevCarl\Extensions\Multiresorts\Repositories;

use PDO;
use DevCarl\Extensions\Multiresorts\Booking\BookingStatus;
use DevCarl\Extensions\Multiresorts\Reviews\ReviewRules;

/**
 * Reviews of the hotels (pm_hotel_review): one per booking, written by its
 * guest, or imported from a previous site (without booking, not verified).
 */
final class ReviewRepository
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function find(int $id): ?array
    {
        return $this->fetchAll('SELECT * FROM pm_hotel_review WHERE id = :id', [':id' => $id])[0] ?? null;
    }

    public function forBooking(int $bookingId): ?array
    {
        return $this->fetchAll('SELECT * FROM pm_hotel_review WHERE id_booking = :booking', [':booking' => $bookingId])[0] ?? null;
    }

    /**
     * Review of a booking by its guest, new or changed: it waits for its
     * check again, and its answer, written for the previous text, goes.
     *
     * @param array<string,mixed> $booking Row of pm_booking.
     * @param array{rating:int,title:string,text:string,name:string,trip:string} $values See ReviewRules::validate().
     */
    public function saveForBooking(array $booking, array $values, int $now): bool
    {
        $params = [
            ':rating' => (int) $values['rating'],
            ':title' => $values['title'],
            ':text' => $values['text'],
            ':name' => $values['name'],
            ':trip' => $values['trip'] !== '' ? $values['trip'] : null,
            ':status' => ReviewRules::PENDING
        ];
        $existing = $this->forBooking((int) $booking['id']);
        if ($existing !== null) {
            $statement = $this->db->prepare(
                'UPDATE pm_hotel_review SET rating = :rating, title = :title, `text` = :text, name = :name, trip = :trip, status = :status,'
                . ' refusal = NULL, reply = NULL, reply_date = NULL, id_reply_user = NULL, publish_date = NULL, edit_date = :now WHERE id = :id'
            );

            return $statement->execute($params + [':now' => $now, ':id' => (int) $existing['id']]);
        }
        $statement = $this->db->prepare(
            'INSERT INTO pm_hotel_review (id_hotel, id_booking, lang, rating, title, `text`, name, trip, stay_date, status, verified, add_date)'
            . ' VALUES (:hotel, :booking, :lang, :rating, :title, :text, :name, :trip, :stay, :status, 1, :now)'
        );

        return $statement->execute($params + [
            ':hotel' => (int) $booking['id_hotel'],
            ':booking' => (int) $booking['id'],
            ':lang' => (int) $booking['lang'],
            ':stay' => (int) $booking['arrival'],
            ':now' => $now
        ]);
    }

    public function deleteForBooking(int $bookingId): bool
    {
        return $this->db->prepare('DELETE FROM pm_hotel_review WHERE id_booking = :booking')->execute([':booking' => $bookingId]);
    }

    public function delete(int $id): bool
    {
        return $this->db->prepare('DELETE FROM pm_hotel_review WHERE id = :id')->execute([':id' => $id]);
    }

    /**
     * Published reviews of a hotel, the latest first.
     *
     * @return array<int,array<string,mixed>>
     */
    public function published(int $hotelId, int $limit, int $offset = 0): array
    {
        return $this->fetchAll(
            'SELECT id, rating, title, `text`, name, trip, stay_date, verified, reply, reply_date, add_date, publish_date FROM pm_hotel_review'
            . ' WHERE id_hotel = :hotel AND status = :status ORDER BY COALESCE(publish_date, add_date) DESC, id DESC'
            . ' LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset),
            [':hotel' => $hotelId, ':status' => ReviewRules::PUBLISHED]
        );
    }

    /**
     * Ratings of the published reviews of hotels.
     *
     * @param int[] $hotelIds
     * @return array<int,array{count:int,average:float,distribution:array<int,int>}> Hotel id => ReviewRules::summary().
     */
    public function summaries(array $hotelIds): array
    {
        [$in, $params] = $this->ids($hotelIds);
        if ($in === '') {
            return [];
        }
        $params[':status'] = ReviewRules::PUBLISHED;
        $ratings = [];
        foreach ($this->fetchAll("SELECT id_hotel, rating FROM pm_hotel_review WHERE id_hotel IN ($in) AND status = :status", $params) as $row) {
            $ratings[(int) $row['id_hotel']][] = (int) $row['rating'];
        }
        $summaries = [];
        foreach ($ratings as $hotelId => $list) {
            $summaries[$hotelId] = ReviewRules::summary($list);
        }

        return $summaries;
    }

    /**
     * Whether a hotel has published reviews that no stay booked on the site vouches for (imported ones).
     */
    public function hasUnverified(int $hotelId): bool
    {
        return $this->fetchAll(
            'SELECT 1 FROM pm_hotel_review WHERE id_hotel = :hotel AND status = :status AND verified = 0 LIMIT 1',
            [':hotel' => $hotelId, ':status' => ReviewRules::PUBLISHED]
        ) !== [];
    }

    /**
     * Reviews of hotels for the administration, with the reference of their
     * booking: those to check first, the oldest first, then the latest.
     *
     * @param int[] $hotelIds
     * @return array<int,array<string,mixed>>
     */
    public function forHotels(array $hotelIds, string $status = '', int $limit = 200): array
    {
        [$in, $params] = $this->ids($hotelIds);
        if ($in === '') {
            return [];
        }
        $where = '';
        if (in_array($status, ReviewRules::STATUSES, true)) {
            $where = ' AND v.status = :status';
            $params[':status'] = $status;
        }
        $params[':pending'] = ReviewRules::PENDING;
        $params[':pending_order'] = ReviewRules::PENDING;

        return $this->fetchAll(
            "SELECT v.*, b.reference, b.firstname, b.lastname, b.email FROM pm_hotel_review v LEFT JOIN pm_booking b ON b.id = v.id_booking"
            . " WHERE v.id_hotel IN ($in)" . $where
            . ' ORDER BY v.status = :pending DESC, CASE WHEN v.status = :pending_order THEN COALESCE(v.edit_date, v.add_date) ELSE -COALESCE(v.publish_date, v.add_date) END, v.id DESC'
            . ' LIMIT ' . max(1, $limit),
            $params
        );
    }

    /**
     * @param int[] $hotelIds
     */
    public function countPending(array $hotelIds): int
    {
        [$in, $params] = $this->ids($hotelIds);
        if ($in === '') {
            return 0;
        }
        $params[':status'] = ReviewRules::PENDING;
        $statement = $this->db->prepare("SELECT COUNT(*) FROM pm_hotel_review WHERE id_hotel IN ($in) AND status = :status");
        $statement->execute($params);

        return (int) $statement->fetchColumn();
    }

    /**
     * Published or refused (with its reason) by the administration.
     */
    public function moderate(int $id, string $status, ?string $reason, int $now): bool
    {
        if (!in_array($status, [ReviewRules::PUBLISHED, ReviewRules::REFUSED], true)) {
            return false;
        }
        $statement = $this->db->prepare('UPDATE pm_hotel_review SET status = :status, refusal = :reason, publish_date = :published WHERE id = :id');

        return $statement->execute([
            ':status' => $status,
            ':reason' => $status === ReviewRules::REFUSED ? $reason : null,
            ':published' => $status === ReviewRules::PUBLISHED ? $now : null,
            ':id' => $id
        ]);
    }

    /**
     * Answer of the hotel, shown under the review; an empty answer removes it.
     */
    public function reply(int $id, string $reply, int $userId, int $now): bool
    {
        $reply = trim($reply);
        $statement = $this->db->prepare('UPDATE pm_hotel_review SET reply = :reply, reply_date = :now, id_reply_user = :user WHERE id = :id');

        return $statement->execute([
            ':reply' => $reply !== '' ? $reply : null,
            ':now' => $reply !== '' ? $now : null,
            ':user' => $reply !== '' ? $userId : null,
            ':id' => $id
        ]);
    }

    /**
     * Bookings whose guests are invited to review their stay: confirmed,
     * with rooms, not from a platform, left between two days, neither
     * invited nor reviewed yet.
     *
     * @return int[]
     */
    public function toInvite(string $fromDay, string $toDay): array
    {
        $day = static function (string $date): int {
            return (int) gmmktime(0, 0, 0, (int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
        };
        $rows = $this->fetchAll(
            'SELECT b.id FROM pm_booking b WHERE b.status = :status AND b.id_calendar IS NULL AND b.review_invited IS NULL'
            . ' AND b.departure BETWEEN :from AND :to'
            . ' AND EXISTS (SELECT 1 FROM pm_booking_room r WHERE r.id_booking = b.id)'
            . ' AND NOT EXISTS (SELECT 1 FROM pm_hotel_review v WHERE v.id_booking = b.id)'
            . ' ORDER BY b.departure, b.id LIMIT 200',
            [':status' => BookingStatus::CONFIRMED, ':from' => $day($fromDay), ':to' => $day($toDay)]
        );

        return array_map('intval', array_column($rows, 'id'));
    }

    public function markInvited(int $bookingId, int $now): void
    {
        $this->db->prepare('UPDATE pm_booking SET review_invited = :now WHERE id = :id')->execute([':now' => $now, ':id' => $bookingId]);
    }

    /**
     * @param int[] $ids
     * @return array{0:string,1:array<string,int>}
     */
    private function ids(array $ids): array
    {
        $params = [];
        foreach (array_values(array_unique(array_map('intval', $ids))) as $index => $id) {
            $params[':id' . $index] = $id;
        }

        return [implode(', ', array_keys($params)), $params];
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
