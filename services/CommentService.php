<?php

namespace DevCarl\Services;

use DevCarl\Common\Services\DemoVisitors;
use DevCarl\Common\Utils\DbUtils;

class CommentService
{
    protected $pms_db;

    public function __construct($db)
    {
        $this->pms_db = $db;
    }

    /**
     * Get comments for the given item (e.g., article, page).
     *
     * @param string $itemType The type of item (e.g., 'article', 'page').
     * @param int $itemId The ID of the item.
     * @return array List of comments for the given item.
     */
    public function getComments($itemType, $itemId)
    {
        $comments = [];
        if (!in_array($itemType, ['article', 'page'], true) || (int) $itemId <= 0) {
            return $comments;
        }

        $stmt = $this->pms_db->prepare(
            'SELECT id, name, msg, rating, add_date FROM pm_comment'
            . ' WHERE id_item = :id_item AND item_type = :item_type AND checked = 1'
            . ' ORDER BY add_date DESC, id DESC'
        );
        $itemId = (int) $itemId;
        $stmt->bindParam(':id_item', $itemId, \PDO::PARAM_INT);
        $stmt->bindParam(':item_type', $itemType, \PDO::PARAM_STR);

        if ($stmt->execute()) {
            $comments = $stmt->fetchAll();
        }

        return $comments;
    }

    /**
     * Check whether an e-mail address or IP address already rated an item.
     */
    public function hasExistingRating($itemType, $itemId, $email, $ip)
    {
        if (!in_array($itemType, ['article', 'page'], true) || (int) $itemId <= 0) {
            return false;
        }

        $statement = $this->pms_db->prepare(
            'SELECT 1 FROM pm_comment WHERE item_type = :item_type AND id_item = :id_item'
            . ' AND rating BETWEEN 1 AND 5 AND (UPPER(email) = :email OR ip = :ip) LIMIT 1'
        );
        if (!$statement->execute([
            ':item_type' => $itemType,
            ':id_item' => (int) $itemId,
            ':email' => mb_strtoupper((string) $email, 'UTF-8'),
            ':ip' => (string) $ip
        ])) {
            return false;
        }

        return $statement->fetchColumn() !== false;
    }

    /**
     * Store a new comment in the moderation queue.
     */
    public function createPendingComment($itemType, $itemId, $name, $email, $message, $rating, $ip)
    {
        if (
            !in_array($itemType, ['article', 'page'], true)
            || (int) $itemId <= 0
            || ($rating !== null && ((int) $rating < 1 || (int) $rating > 5))
        ) {
            return false;
        }

        $insert = DbUtils::dbPrepareInsert($this->pms_db, 'pm_comment', [
            'id_item' => (int) $itemId,
            'item_type' => $itemType,
            'name' => (string) $name,
            'email' => (string) $email,
            'msg' => (string) $message,
            'rating' => $rating === null ? null : (int) $rating,
            'checked' => 0,
            'add_date' => time(),
            'ip' => (string) $ip
        ]);

        if (!$insert->execute()) {
            return false;
        }
        DemoVisitors::recordInsert($this->pms_db, 'pm_comment');

        return true;
    }
}
