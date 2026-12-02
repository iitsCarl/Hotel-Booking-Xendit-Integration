<?php

namespace DevCarl\Extensions\Multiresorts\Repositories;

use PDO;
use DevCarl\Common\Utils\StrUtils;
use DevCarl\Extensions\Multiresorts\Account\OwnerApplication;

/**
 * Applications of hotel owners (pm_owner_request) and the draft hotel
 * created for an owner whose application is accepted.
 */
final class OwnerRequestRepository
{
    private const WITH_USER = 'SELECT r.*, u.firstname, u.lastname, u.email, u.type AS user_type FROM pm_owner_request r JOIN pm_user u ON u.id = r.id_user';

    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * @param array<string,string> $values Values of OwnerApplication.
     */
    public function create(int $userId, int $lang, array $values, int $now): int
    {
        $statement = $this->db->prepare(
            'INSERT INTO pm_owner_request (id_user, lang, hotel_name, city, country, phone, website, rooms, message, status, add_date)'
            . ' VALUES (:user, :lang, :hotel, :city, :country, :phone, :website, :rooms, :message, :status, :now)'
        );
        $done = $statement !== false && $statement->execute([
            ':user' => $userId,
            ':lang' => $lang,
            ':hotel' => $values['hotel_name'],
            ':city' => $values['city'],
            ':country' => $values['country'],
            ':phone' => $values['phone'],
            ':website' => OwnerApplication::website($values['website']),
            ':rooms' => $values['rooms'] !== '' ? (int) $values['rooms'] : null,
            ':message' => $values['message'],
            ':status' => OwnerApplication::PENDING,
            ':now' => $now
        ]);

        return $done ? (int) $this->db->lastInsertId() : 0;
    }

    public function latestFor(int $userId): ?array
    {
        return $this->fetchAll('SELECT * FROM pm_owner_request WHERE id_user = :user ORDER BY id DESC LIMIT 1', [':user' => $userId])[0] ?? null;
    }

    public function find(int $id): ?array
    {
        return $this->fetchAll(self::WITH_USER . ' WHERE r.id = :id', [':id' => $id])[0] ?? null;
    }

    /**
     * Applications waiting for an answer, the oldest first.
     *
     * @return array<int,array<string,mixed>>
     */
    public function pending(): array
    {
        return $this->fetchAll(self::WITH_USER . ' WHERE r.status = :pending ORDER BY r.add_date, r.id', [':pending' => OwnerApplication::PENDING]);
    }

    /**
     * Applications answered, the latest first.
     *
     * @return array<int,array<string,mixed>>
     */
    public function answered(int $limit = 30): array
    {
        return $this->fetchAll(
            self::WITH_USER . ' WHERE r.status <> :pending ORDER BY r.decision_date DESC, r.id DESC LIMIT ' . max(1, $limit),
            [':pending' => OwnerApplication::PENDING]
        );
    }

    public function countPending(): int
    {
        $statement = $this->db->prepare('SELECT COUNT(*) FROM pm_owner_request WHERE status = :pending');

        return $statement !== false && $statement->execute([':pending' => OwnerApplication::PENDING]) ? (int) $statement->fetchColumn() : 0;
    }

    public function markApproved(int $id, int $adminId, int $hotelId, int $now): bool
    {
        return $this->answer($id, OwnerApplication::APPROVED, $adminId, $now, null, $hotelId);
    }

    public function markDeclined(int $id, int $adminId, string $reply, int $now): bool
    {
        return $this->answer($id, OwnerApplication::DECLINED, $adminId, $now, $reply, null);
    }

    /**
     * Draft hotel of an accepted owner, in every language: unpublished, owned
     * by the applicant, with the name, the place and the contact details of
     * the application. The owner completes it; the administration publishes it.
     *
     * @return int Id of the hotel, 0 when it could not be created.
     */
    public function createDraftHotel(array $request, int $now): int
    {
        $languages = $this->db->query('SELECT id FROM pm_lang ORDER BY main DESC, `rank`, id')->fetchAll(PDO::FETCH_COLUMN);
        if ($languages === []) {
            return 0;
        }
        $id = (int) $this->db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_hotel')->fetchColumn();
        $rank = (int) $this->db->query('SELECT COALESCE(MAX(`rank`), 0) + 1 FROM pm_hotel')->fetchColumn();
        $baseAlias = StrUtils::textFormat((string) $request['hotel_name']);
        $baseAlias = $baseAlias !== '' ? mb_substr($baseAlias, 0, 90) : 'hotel-' . $id;
        $taken = $this->db->prepare('SELECT 1 FROM pm_hotel WHERE lang = :lang AND alias = :alias LIMIT 1');
        $insert = $this->db->prepare(
            'INSERT INTO pm_hotel (id, lang, users, title, subtitle, alias, descr, text, address, email, phone, web, checked, home, `rank`, add_date, edit_date)'
            . " VALUES (:id, :lang, :users, :title, '', :alias, '', '', :address, :email, :phone, :web, 0, 0, :rank, :added, :edited)"
        );
        $address = implode(', ', array_filter([(string) $request['city'], (string) $request['country']], 'strlen'));
        foreach ($languages as $lang) {
            $alias = $baseAlias;
            for ($suffix = 2; ; $suffix++) {
                $taken->execute([':lang' => (int) $lang, ':alias' => $alias]);
                if ($taken->fetchColumn() === false) {
                    break;
                }
                $alias = $baseAlias . '-' . $suffix;
            }
            $done = $insert->execute([
                ':id' => $id,
                ':lang' => (int) $lang,
                ':users' => (string) (int) $request['id_user'],
                ':title' => (string) $request['hotel_name'],
                ':alias' => $alias,
                ':address' => $address,
                ':email' => (string) ($request['email'] ?? ''),
                ':phone' => (string) $request['phone'],
                ':web' => (string) $request['website'],
                ':rank' => $rank,
                ':added' => $now,
                ':edited' => $now
            ]);
            if (!$done) {
                return 0;
            }
        }

        return $id;
    }

    private function answer(int $id, string $status, int $adminId, int $now, ?string $reply, ?int $hotelId): bool
    {
        $statement = $this->db->prepare(
            'UPDATE pm_owner_request SET status = :status, id_admin = :admin, decision_date = :now, reply = :reply, id_hotel = :hotel'
            . ' WHERE id = :id AND status = :pending'
        );

        return $statement !== false
            && $statement->execute([':status' => $status, ':admin' => $adminId, ':now' => $now, ':reply' => $reply, ':hotel' => $hotelId, ':id' => $id, ':pending' => OwnerApplication::PENDING])
            && $statement->rowCount() === 1;
    }

    private function fetchAll(string $sql, array $params): array
    {
        $statement = $this->db->prepare($sql);
        if ($statement === false || !$statement->execute($params)) {
            error_log('Multiresorts owner request query failed.');
            return [];
        }

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
