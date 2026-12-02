<?php

namespace DevCarl\Admin\Services;

use DevCarl\Common\Utils\DbUtils;
use PDO;

class EditLockService
{
    public const TIMEOUT = 120;

    private $db;
    private $available;

    public function __construct($db)
    {
        $this->db = $db;
        $this->available = $db !== false && DbUtils::dbTableExists($db, 'pm_edit_lock');
    }

    public function isAvailable()
    {
        return $this->available;
    }

    public function acquire($module, $itemId, $userId, $token)
    {
        if (!$this->available || !$this->validIdentity($module, $itemId, $userId, $token)) {
            return ['owned' => true, 'owner' => ''];
        }

        $now = time();
        $this->deleteExpired($now);

        $insert = $this->db->prepare(
            'INSERT IGNORE INTO `pm_edit_lock` (`module`, `item_id`, `user_id`, `lock_token`, `last_seen`)
             VALUES (:module, :item_id, :user_id, :lock_token, :last_seen)'
        );
        $insert->execute([
            ':module' => $module,
            ':item_id' => $itemId,
            ':user_id' => $userId,
            ':lock_token' => $token,
            ':last_seen' => $now
        ]);

        $lock = $this->find($module, $itemId);
        if ($lock
            && (int) $lock['user_id'] === $userId
            && !hash_equals((string) $lock['lock_token'], $token)
        ) {
            $takeover = $this->db->prepare(
                'UPDATE `pm_edit_lock` SET `lock_token` = :lock_token, `last_seen` = :last_seen
                 WHERE `module` = :module AND `item_id` = :item_id
                   AND `user_id` = :user_id AND `lock_token` = :previous_token'
            );
            $takeover->execute([
                ':lock_token' => $token,
                ':last_seen' => $now,
                ':module' => $module,
                ':item_id' => $itemId,
                ':user_id' => $userId,
                ':previous_token' => (string) $lock['lock_token']
            ]);
            $lock = $this->find($module, $itemId);
        }
        $owned = $lock
            && (int) $lock['user_id'] === $userId
            && hash_equals((string) $lock['lock_token'], $token);

        if ($owned) {
            $this->heartbeat($module, $itemId, $userId, $token);
        }

        return [
            'owned' => $owned,
            'owner' => $lock ? $this->ownerName($lock) : ''
        ];
    }

    public function heartbeat($module, $itemId, $userId, $token)
    {
        if (!$this->available || !$this->validIdentity($module, $itemId, $userId, $token)) {
            return !$this->available;
        }

        $stmt = $this->db->prepare(
            'UPDATE `pm_edit_lock` SET `last_seen` = :last_seen
             WHERE `module` = :module AND `item_id` = :item_id
               AND `user_id` = :user_id AND `lock_token` = :lock_token'
        );
        $stmt->execute([
            ':last_seen' => time(),
            ':module' => $module,
            ':item_id' => $itemId,
            ':user_id' => $userId,
            ':lock_token' => $token
        ]);
        return $stmt->rowCount() === 1;
    }

    public function release($module, $itemId, $userId, $token)
    {
        if (!$this->available || !$this->validIdentity($module, $itemId, $userId, $token)) {
            return !$this->available;
        }

        $stmt = $this->db->prepare(
            'DELETE FROM `pm_edit_lock`
             WHERE `module` = :module AND `item_id` = :item_id
               AND `user_id` = :user_id AND `lock_token` = :lock_token'
        );
        return $stmt->execute([
            ':module' => $module,
            ':item_id' => $itemId,
            ':user_id' => $userId,
            ':lock_token' => $token
        ]);
    }

    private function find($module, $itemId)
    {
        $stmt = $this->db->prepare(
            'SELECT l.user_id, l.lock_token, u.login, u.firstname, u.lastname
             FROM `pm_edit_lock` l
             LEFT JOIN `pm_user` u ON u.id = l.user_id
             WHERE l.module = :module AND l.item_id = :item_id LIMIT 1'
        );
        $stmt->execute([':module' => $module, ':item_id' => $itemId]);
        $lock = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($lock) ? $lock : null;
    }

    private function deleteExpired($now)
    {
        $stmt = $this->db->prepare('DELETE FROM `pm_edit_lock` WHERE `last_seen` < :expires');
        $stmt->execute([':expires' => $now - self::TIMEOUT]);
    }

    private function ownerName(array $lock)
    {
        $fullName = trim((string) ($lock['firstname'] ?? '') . ' ' . (string) ($lock['lastname'] ?? ''));
        return $fullName !== '' ? $fullName : (string) ($lock['login'] ?? '');
    }

    private function validIdentity($module, $itemId, $userId, $token)
    {
        return is_string($module)
            && preg_match('/^[a-z][a-z0-9_]{0,63}$/', $module)
            && (int) $itemId > 0
            && (int) $userId > 0
            && is_string($token)
            && preg_match('/^[a-f0-9]{64}$/', $token);
    }
}
