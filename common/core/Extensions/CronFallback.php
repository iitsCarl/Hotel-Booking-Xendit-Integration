<?php

namespace DevCarl\Common\Core\Extensions;

use DevCarl\Common\Services\OptionStore;

/**
 * Fallback of the cron of the server, as WP-Cron does: shared hostings often
 * have no cron, and the scheduled tasks of the extensions would then never
 * run. When no run of the tasks has started for LATE_AFTER seconds, the next
 * request runs the due tasks once its response is sent (PHP-FPM only, so
 * that no visitor waits for them), under the lock of "bin/devcarl cron".
 *
 * A working cron keeps the last run fresh, so the fallback never starts.
 * PMS_CRON_FALLBACK set to false in config.php turns it off.
 */
final class CronFallback
{
    /** Seconds without a run of the tasks after which a request runs them. */
    public const LATE_AFTER = 600;

    /** Seconds between two runs started by requests. */
    public const RETRY_AFTER = 300;

    /** Seconds without a run from the command line after which the cron of the server is taken as gone (TaskHealth). */
    public const MISSING_AFTER = 86400;

    /**
     * Lock file shared by "bin/devcarl cron" and the fallback.
     */
    public static function lockFile(): string
    {
        $root = str_replace('\\', '/', realpath(SYSBASE) ?: SYSBASE);

        return sys_get_temp_dir() . '/devcarl-cron-' . md5(rtrim($root, '/') . '/') . '.lock';
    }

    public static function isDue(ExtensionRegistry $registry, OptionStore $options, int $now): bool
    {
        return $registry->getCronTasks() !== []
            && $now - (int) $options->get(CronRunner::STATE_SCOPE, 'last_run', 0) >= self::LATE_AFTER
            && $now - (int) $options->get(CronRunner::STATE_SCOPE, 'last_fallback', 0) >= self::RETRY_AFTER;
    }

    /**
     * Run the due tasks, unless a run already holds the lock.
     *
     * @param mixed $db Database connection handed to the task handlers.
     * @return array<string,string>|null Task name => result, or null when another run holds the lock.
     */
    public static function run($db, ExtensionRegistry $registry, OptionStore $options, string $lockFile, int $now): ?array
    {
        // Noted first, so that the requests arriving meanwhile do not start a run too.
        $options->set(CronRunner::STATE_SCOPE, 'last_fallback', $now);
        $lock = @fopen($lockFile, 'c');
        if ($lock !== false && !flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            return null;
        }

        try {
            return (new CronRunner($db, $registry, $options))->run($now, CronRunner::SOURCE_VISIT);
        } finally {
            if ($lock !== false) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    /**
     * Whether the requests of this site can run the tasks: PHP-FPM sends the
     * response before them, and the fallback is not turned off.
     */
    public static function available(): bool
    {
        return function_exists('fastcgi_finish_request') && !(defined('PMS_CRON_FALLBACK') && !PMS_CRON_FALLBACK);
    }

    /**
     * Run the late tasks after the response of this request.
     *
     * @param mixed $db
     */
    public static function afterResponse($db, ExtensionRegistry $registry): void
    {
        if (PHP_SAPI === 'cli' || !self::available() || $registry->getCronTasks() === []) {
            return;
        }

        register_shutdown_function(static function () use ($db, $registry): void {
            $error = error_get_last();
            if (is_array($error) && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
                return;
            }
            try {
                $options = new OptionStore($db);
                $now = time();
                if (!self::isDue($registry, $options, $now)) {
                    return;
                }
                // The visitor gets the page and its session back before the tasks run.
                if (session_status() === PHP_SESSION_ACTIVE) {
                    session_write_close();
                }
                fastcgi_finish_request();
                ignore_user_abort(true);
                @set_time_limit(120);
                self::run($db, $registry, $options, self::lockFile(), $now);
            } catch (\Throwable $exception) {
                error_log('Scheduled tasks run after a request failed: ' . $exception->getMessage());
            }
        });
    }
}
