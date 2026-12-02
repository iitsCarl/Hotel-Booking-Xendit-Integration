<?php

namespace DevCarl\Admin\Services;

use DevCarl\Common\Utils\DbUtils;
use PDO;

class AutosaveService
{
    public const RETENTION = 2592000;

    private $db;
    private $available;

    public function __construct($db)
    {
        $this->db = $db;
        $this->available = $db !== false && DbUtils::dbTableExists($db, 'pm_autosave');
    }

    public function isAvailable()
    {
        return $this->available;
    }

    public function find($module, $itemKey)
    {
        if (!$this->available || !$this->validKey($module, $itemKey)) {
            return null;
        }

        $this->deleteExpired();
        $stmt = $this->db->prepare(
            'SELECT a.module, a.item_key, a.user_id, a.payload, a.base_hash, a.schema_hash, a.updated_at,
                    u.login, u.firstname, u.lastname
             FROM `pm_autosave` a
             LEFT JOIN `pm_user` u ON u.id = a.user_id
             WHERE a.module = :module AND a.item_key = :item_key LIMIT 1'
        );
        $stmt->execute([':module' => $module, ':item_key' => $itemKey]);
        $draft = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($draft)) {
            return null;
        }

        $fullName = trim((string) ($draft['firstname'] ?? '') . ' ' . (string) ($draft['lastname'] ?? ''));
        $login = (string) ($draft['login'] ?? '');
        $draft['owner'] = $fullName !== '' ? $fullName : ($login !== '' ? $login : '#' . (int) $draft['user_id']);
        unset($draft['login'], $draft['firstname'], $draft['lastname']);
        return $draft;
    }

    public function save($module, $itemKey, $userId, $payload, $baseHash, $schemaHash)
    {
        if (!$this->available
            || !$this->validKey($module, $itemKey)
            || (int) $userId <= 0
            || !is_string($payload)
            || strlen($payload) > 2097152
            || !$this->validHash($baseHash)
            || !$this->validHash($schemaHash)
        ) {
            return false;
        }

        $stmt = $this->db->prepare(
            'INSERT INTO `pm_autosave` (`module`, `item_key`, `user_id`, `payload`, `base_hash`, `schema_hash`, `updated_at`)
             VALUES (:module, :item_key, :user_id, :payload, :base_hash, :schema_hash, :updated_at)
             ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), payload = VALUES(payload),
                 base_hash = VALUES(base_hash), schema_hash = VALUES(schema_hash), updated_at = VALUES(updated_at)'
        );
        return $stmt->execute([
            ':module' => $module,
            ':item_key' => $itemKey,
            ':user_id' => (int) $userId,
            ':payload' => $payload,
            ':base_hash' => $baseHash,
            ':schema_hash' => $schemaHash,
            ':updated_at' => time()
        ]);
    }

    public function delete($module, $itemKey)
    {
        if (!$this->available || !$this->validKey($module, $itemKey)) {
            return !$this->available;
        }
        $stmt = $this->db->prepare('DELETE FROM `pm_autosave` WHERE module = :module AND item_key = :item_key');
        return $stmt->execute([':module' => $module, ':item_key' => $itemKey]);
    }

    private function deleteExpired()
    {
        $stmt = $this->db->prepare('DELETE FROM `pm_autosave` WHERE updated_at < :expires');
        $stmt->execute([':expires' => time() - self::RETENTION]);
    }

    private function validKey($module, $itemKey)
    {
        return is_string($module)
            && preg_match('/^[a-z][a-z0-9_]{0,63}$/', $module)
            && is_string($itemKey)
            && preg_match('/^(?:item:[1-9][0-9]*|new:[a-f0-9]{64})$/', $itemKey);
    }

    private function validHash($hash)
    {
        return is_string($hash) && preg_match('/^[a-f0-9]{64}$/', $hash);
    }
}
