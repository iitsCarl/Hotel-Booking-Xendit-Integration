<?php

namespace DevCarl\Extensions\Multiresorts\Account;

/**
 * What the extension keeps for a customer account that its owner deletes
 * (hook account.deleting of DevCarl CMS): the details of the customer area
 * and the applications of owner are erased; the bookings and the requests
 * when full, which the hotels must keep, lose their link to the account.
 */
final class AccountEraser
{
    /** @var \PDO */
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function forget($userId): void
    {
        $userId = (int) $userId;
        if ($userId <= 0) {
            return;
        }
        $this->db->beginTransaction();
        try {
            foreach ([
                'DELETE FROM pm_customer WHERE id_user = :user',
                'DELETE FROM pm_owner_request WHERE id_user = :user',
                'UPDATE pm_booking SET id_user = NULL WHERE id_user = :user',
                'UPDATE pm_availability_request SET id_user = NULL WHERE id_user = :user'
            ] as $sql) {
                $this->db->prepare($sql)->execute([':user' => $userId]);
            }
            $this->db->commit();
        } catch (\Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }
    }
}
