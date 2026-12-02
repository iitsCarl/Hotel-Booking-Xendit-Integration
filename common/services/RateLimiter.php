<?php

namespace DevCarl\Common\Services;

/**
 * Limiter for form abuse and credential stuffing.
 *
 * Counters live in the shared pm_rate_limit table so that a client cannot
 * reset them by discarding its session cookie. The session store is only a
 * fallback for installations whose schema predates that table, or when the
 * database is unavailable.
 */
class RateLimiter
{
    private const SESSION_KEY = 'pms_rate_limits';
    private const MAX_BUCKETS = 256;
    private const TABLE = 'pm_rate_limit';
    private const PRUNE_PROBABILITY = 50;

    /** @var \PDO|null */
    private static $db = null;

    /**
     * Enable the shared store. Passing null restores the session store.
     */
    public static function useDatabase($db)
    {
        self::$db = $db instanceof \PDO ? $db : null;
    }

    public static function tooManyAttempts($key, $maximumAttempts, $windowSeconds)
    {
        $maximumAttempts = max(1, (int) $maximumAttempts);
        $count = self::databaseCount($key);
        if ($count !== null) {
            return $count >= $maximumAttempts;
        }

        $bucket = self::getBucket($key, $windowSeconds);
        return (int) $bucket['count'] >= $maximumAttempts;
    }

    public static function hit($key, $windowSeconds)
    {
        $count = self::databaseHit($key, $windowSeconds);
        if ($count !== null) {
            return $count;
        }

        $bucketKey = self::bucketKey($key);
        $bucket = self::getBucket($key, $windowSeconds);
        $bucket['count'] = (int) $bucket['count'] + 1;
        $_SESSION[self::SESSION_KEY][$bucketKey] = $bucket;
        return $bucket['count'];
    }

    public static function clear($key)
    {
        self::runDatabase(static function (\PDO $db) use ($key) {
            $statement = $db->prepare('DELETE FROM ' . self::TABLE . ' WHERE bucket = :bucket');
            return $statement && $statement->execute([':bucket' => self::bucketKey($key)]) ? true : null;
        });

        unset($_SESSION[self::SESSION_KEY][self::bucketKey($key)]);
        if (empty($_SESSION[self::SESSION_KEY])) {
            unset($_SESSION[self::SESSION_KEY]);
        }
    }

    /**
     * @return int|null Current count, or null when the shared store is unusable.
     */
    private static function databaseCount($key)
    {
        return self::runDatabase(static function (\PDO $db) use ($key) {
            $statement = $db->prepare(
                'SELECT hits FROM ' . self::TABLE . ' WHERE bucket = :bucket AND expires_at > :now'
            );
            if (!$statement || !$statement->execute([':bucket' => self::bucketKey($key), ':now' => time()])) {
                return null;
            }
            $hits = $statement->fetchColumn();
            return $hits === false ? 0 : (int) $hits;
        });
    }

    /**
     * Increment atomically: the UPDATE resets an expired window in the same
     * statement, and a concurrent first hit is resolved by retrying it.
     *
     * @return int|null New count, or null when the shared store is unusable.
     */
    private static function databaseHit($key, $windowSeconds)
    {
        return self::runDatabase(static function (\PDO $db) use ($key, $windowSeconds) {
            $now = time();
            $expiresAt = $now + max(1, min(86400, (int) $windowSeconds));
            $bucket = self::bucketKey($key);

            // MySQL evaluates single-table UPDATE assignments left to right:
            // hits must be computed before expires_at is renewed.
            $update = $db->prepare(
                'UPDATE ' . self::TABLE . ' SET'
                . ' hits = CASE WHEN expires_at <= :now_hits THEN 1 ELSE hits + 1 END,'
                . ' expires_at = CASE WHEN expires_at <= :now_expiry THEN :expires_at ELSE expires_at END'
                . ' WHERE bucket = :bucket'
            );
            $insert = $db->prepare(
                'INSERT INTO ' . self::TABLE . ' (bucket, hits, expires_at) VALUES (:bucket, 1, :expires_at)'
            );
            $select = $db->prepare('SELECT hits FROM ' . self::TABLE . ' WHERE bucket = :bucket');
            if (!$update || !$insert || !$select) {
                return null;
            }

            $updateParams = [
                ':now_hits' => $now,
                ':now_expiry' => $now,
                ':expires_at' => $expiresAt,
                ':bucket' => $bucket
            ];
            for ($attempt = 0; $attempt < 2; $attempt++) {
                if (!$update->execute($updateParams)) {
                    return null;
                }
                if ($update->rowCount() > 0) {
                    break;
                }
                try {
                    if ($insert->execute([':bucket' => $bucket, ':expires_at' => $expiresAt])) {
                        break;
                    }
                } catch (\PDOException $exception) {
                    // A concurrent request created the bucket first: retry the UPDATE.
                }
            }

            if (!$select->execute([':bucket' => $bucket])) {
                return null;
            }
            $hits = $select->fetchColumn();
            if ($hits === false) {
                return null;
            }

            if (random_int(1, self::PRUNE_PROBABILITY) === 1) {
                $prune = $db->prepare('DELETE FROM ' . self::TABLE . ' WHERE expires_at <= :now');
                if ($prune) {
                    $prune->execute([':now' => $now]);
                }
            }

            return (int) $hits;
        });
    }

    private static function runDatabase(callable $operation)
    {
        if (self::$db === null) {
            return null;
        }

        try {
            $result = $operation(self::$db);
        } catch (\Throwable $exception) {
            $result = null;
        }

        if ($result === null) {
            // Table missing (schema not migrated) or database unavailable:
            // keep limiting through the session for the rest of the request.
            error_log('Rate limiter shared store unavailable; falling back to the session store.');
            self::$db = null;
        }

        return $result;
    }

    private static function getBucket($key, $windowSeconds)
    {
        $now = time();
        $windowSeconds = max(1, min(86400, (int) $windowSeconds));
        $bucketKey = self::bucketKey($key);
        self::prune($now, $bucketKey);
        $bucket = $_SESSION[self::SESSION_KEY][$bucketKey] ?? null;

        if (
            !is_array($bucket)
            || !isset($bucket['started'], $bucket['count'])
            || (int) $bucket['started'] > $now
            || (int) ($bucket['expires'] ?? ((int) $bucket['started'] + $windowSeconds)) <= $now
        ) {
            $bucket = ['started' => $now, 'expires' => $now + $windowSeconds, 'count' => 0];
            $_SESSION[self::SESSION_KEY][$bucketKey] = $bucket;
        }

        return $bucket;
    }

    private static function bucketKey($key)
    {
        return hash('sha256', (string) $key);
    }

    private static function prune($now, $currentKey)
    {
        if (!isset($_SESSION[self::SESSION_KEY]) || !is_array($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = [];
            return;
        }

        foreach ($_SESSION[self::SESSION_KEY] as $key => $bucket) {
            if (
                !is_array($bucket)
                || !isset($bucket['started'], $bucket['count'])
                || (int) ($bucket['expires'] ?? ((int) $bucket['started'] + 86400)) <= $now
            ) {
                unset($_SESSION[self::SESSION_KEY][$key]);
            }
        }

        if (
            !isset($_SESSION[self::SESSION_KEY][$currentKey])
            && count($_SESSION[self::SESSION_KEY]) >= self::MAX_BUCKETS
        ) {
            uasort($_SESSION[self::SESSION_KEY], static function ($left, $right) {
                return (int) ($left['started'] ?? 0) <=> (int) ($right['started'] ?? 0);
            });
            while (count($_SESSION[self::SESSION_KEY]) >= self::MAX_BUCKETS) {
                array_shift($_SESSION[self::SESSION_KEY]);
            }
        }
    }
}
