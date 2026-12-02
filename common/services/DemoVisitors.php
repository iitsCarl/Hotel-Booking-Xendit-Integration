<?php

namespace DevCarl\Common\Services;

use PDO;

/**
 * Public demo (PMS_DEMO): what its visitors create on the site (bookings,
 * messages, comments…) is noted, and `php bin/devcarl demo:reset`, run every
 * night, removes it, with the drafts left in the administration by the public
 * account. Nothing is noted on another site, for a request of the site's own
 * address (PMS_DEMO at 0), nor from the command line.
 */
final class DemoVisitors
{
    /** Scope of pm_option where the rows are noted, one option per row. */
    public const SCOPE = '_demo_visitors';
    /** Drafts and edit locks older than this are removed by the reset. */
    public const DRAFT_AGE = 3600;
    private const TABLE_PATTERN = '/^pm_[a-z0-9_]{1,50}$/';

    public static function isVisitor(): bool
    {
        return PHP_SAPI !== 'cli' && defined('PMS_DEMO') && PMS_DEMO == 1;
    }

    /**
     * Notes a row that a visitor of the public demo has just created.
     *
     * @param PDO|false $db
     */
    public static function record($db, string $table, int $id): void
    {
        if (self::isVisitor()) {
            self::note($db, $table, $id);
        }
    }

    /**
     * Notes the row a visitor of the public demo has just inserted in a table.
     *
     * @param PDO|false $db
     */
    public static function recordInsert($db, string $table): void
    {
        if (self::isVisitor() && $db instanceof PDO) {
            self::note($db, $table, (int) $db->lastInsertId());
        }
    }

    /**
     * Notes a row for the next reset, whoever created it.
     *
     * @param PDO|false $db
     */
    public static function note($db, string $table, int $id): bool
    {
        if (!$db instanceof PDO || $id <= 0 || !preg_match(self::TABLE_PATTERN, $table)) {
            return false;
        }

        return (new OptionStore($db))->set(self::SCOPE, $table . '.' . $id, time());
    }

    /**
     * Removes the rows noted (the lines of a booking go with it, through
     * their foreign keys), forgets them, then removes the drafts and edit
     * locks of the administration not used for DRAFT_AGE.
     *
     * @return array<string,int> Rows removed, by table.
     */
    public static function reset(PDO $db, int $now): array
    {
        $rows = [];
        foreach (array_keys((new OptionStore($db))->all(self::SCOPE)) as $name) {
            if (preg_match('/^(pm_[a-z0-9_]{1,50})\.([1-9][0-9]*)$/', (string) $name, $parts)) {
                $rows[$parts[1]][] = (int) $parts[2];
            }
        }

        $removed = [];
        foreach ($rows as $table => $ids) {
            $removed[$table] = 0;
            foreach (array_chunk($ids, 200) as $chunk) {
                $removed[$table] += self::delete($db, 'DELETE FROM `' . $table . '` WHERE id IN (' . implode(', ', $chunk) . ')', []);
            }
        }
        self::delete($db, 'DELETE FROM pm_option WHERE scope = :scope', [':scope' => self::SCOPE]);

        $before = $now - self::DRAFT_AGE;
        $removed['pm_autosave'] = self::delete($db, 'DELETE FROM pm_autosave WHERE updated_at < :before', [':before' => $before]);
        $removed['pm_edit_lock'] = self::delete($db, 'DELETE FROM pm_edit_lock WHERE last_seen < :before', [':before' => $before]);

        return $removed;
    }

    /**
     * @param array<string,mixed> $params
     */
    private static function delete(PDO $db, string $sql, array $params): int
    {
        try {
            $statement = $db->prepare($sql);
            if ($statement !== false && $statement->execute($params)) {
                return $statement->rowCount();
            }
        } catch (\PDOException $exception) {
            // A table gone (an extension removed, an older schema): nothing to remove there.
        }

        return 0;
    }
}
