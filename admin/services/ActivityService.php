<?php

namespace DevCarl\Admin\Services;

use DevCarl\Common\Utils\DbUtils;
use PDO;

class ActivityService
{
    private $db;
    private $available;

    public function __construct($db)
    {
        $this->db = $db;
        $this->available = $db !== false && DbUtils::dbTableExists($db, 'pm_activity');
    }

    public function isAvailable()
    {
        return $this->available;
    }

    public function record($module, $itemId, $userId, $action)
    {
        if (!$this->available || !$this->validIdentity($module, $itemId, $userId)
            || !in_array($action, ['create', 'update'], true)
        ) {
            return false;
        }

        $stmt = $this->db->prepare(
            'INSERT INTO `pm_activity` (`module`, `item_id`, `user_id`, `action`, `created_at`)
             VALUES (:module, :item_id, :user_id, :action, :created_at)'
        );
        return $stmt->execute([
            ':module' => $module,
            ':item_id' => (int) $itemId,
            ':user_id' => (int) $userId,
            ':action' => $action,
            ':created_at' => time()
        ]);
    }

    public function findLastChange($module, $itemId)
    {
        if (!$this->available || !$this->validModuleItem($module, $itemId)) {
            return null;
        }

        $stmt = $this->db->prepare(
            'SELECT a.user_id, a.action, a.created_at, u.login, u.firstname, u.lastname
             FROM `pm_activity` a
             LEFT JOIN `pm_user` u ON u.id = a.user_id
             WHERE a.module = :module AND a.item_id = :item_id
               AND a.action IN (\'create\', \'update\')
             ORDER BY a.created_at DESC, a.id DESC LIMIT 1'
        );
        $stmt->execute([':module' => $module, ':item_id' => (int) $itemId]);
        $activity = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($activity)) {
            return null;
        }

        $fullName = trim((string) ($activity['firstname'] ?? '') . ' ' . (string) ($activity['lastname'] ?? ''));
        $login = (string) ($activity['login'] ?? '');
        $activity['owner'] = $fullName !== '' ? $fullName : ($login !== '' ? $login : '#' . (int) $activity['user_id']);
        unset($activity['login'], $activity['firstname'], $activity['lastname']);
        return $activity;
    }

    private function validIdentity($module, $itemId, $userId)
    {
        return $this->validModuleItem($module, $itemId) && (int) $userId > 0;
    }

    private function validModuleItem($module, $itemId)
    {
        return is_string($module)
            && preg_match('/^[a-z][a-z0-9_]{0,63}$/', $module)
            && (int) $itemId > 0;
    }
}
