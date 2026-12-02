<?php

namespace DevCarl\Common\Core\Extensions;

/**
 * Health of the scheduled tasks, for the diagnostic screen and the
 * dashboard: who runs them (the server, or the requests of the visitors
 * through CronFallback), since when, how late they are, which task runs
 * or failed. Pure: it reads the state kept by CronRunner and returns a
 * status with the reason of it.
 *
 * The statuses stay calm on purpose. Tasks run by the visits of the site
 * are only late when the site has no visitor, and a site without visitors
 * takes no direct booking meanwhile: the site is told how to do better, not
 * alarmed.
 */
final class TaskHealth
{
    public const OK = 'ok';
    public const NOTICE = 'notice';
    public const WARNING = 'warning';
    public const ERROR = 'error';
    public const NONE = 'none';

    public const MODE_SERVER = 'server';
    public const MODE_VISITS = 'visits';
    public const MODE_NONE = 'none';

    /** The server is taken as running the tasks while its last run is this recent... */
    public const SERVER_ALIVE = 1800;
    /** ...or within one and a half of its usual gap (hosts that run them every hour). */
    private const SERVER_GAP_FACTOR = 1.5;
    /** Longest usual gap of the server taken into account. */
    private const SERVER_GAP_MAX = 10800;
    /** A server that runs the tasks less often than this is told that every minute is better. */
    public const SERVER_SLOW = 900;

    /** Delay tolerated before a task is late: a run of the server may come a few minutes after its time. */
    private const TOLERANCE_SERVER = 600;
    /** Requests only run the tasks late by CronFallback::LATE_AFTER, retried every RETRY_AFTER. */
    private const TOLERANCE_VISITS = CronFallback::LATE_AFTER + CronFallback::RETRY_AFTER;
    /** Tasks run by visits and later than this are a warning. */
    public const LATE_WARNING = 3600;
    /** A task still noted as running after this long, with no lock to tell, is taken as interrupted. */
    public const STUCK_AFTER = 1800;

    /**
     * @param array<string,array{interval:int,label?:string}> $tasks Declared tasks (ExtensionRegistry::getCronTasks()).
     * @param array<string,mixed> $state Scope CronRunner::STATE_SCOPE.
     * @param array<string,mixed> $runs Scope CronRunner::RUN_SCOPE: task => start of its last run.
     * @param array<string,mixed> $results Scope CronRunner::RESULT_SCOPE: task => outcome of its last run.
     * @param bool $fallback Whether the requests can run the tasks (PHP-FPM, fallback not turned off).
     * @param bool|null $lockHeld Whether a run holds the lock of the tasks now, null when unknown.
     * @return array{status:string,reason:string,mode:string,last_automatic:int,last_server:int,server_every:int,delay:int,running:?array,tasks:array<string,array>}
     */
    public static function evaluate(array $tasks, array $state, array $runs, array $results, int $now, bool $fallback, ?bool $lockHeld = null): array
    {
        $lastServer = (int) ($state['last_command_line'] ?? 0);
        $serverEvery = (int) ($state['command_line_every'] ?? 0);
        // Sites updated from a version without this state: their last run was automatic.
        $lastAutomatic = (int) ($state['last_automatic'] ?? $state['last_run'] ?? 0);
        $alive = max(self::SERVER_ALIVE, (int) (min($serverEvery, self::SERVER_GAP_MAX) * self::SERVER_GAP_FACTOR));
        if ($lastServer > 0 && $now - $lastServer <= $alive) {
            $mode = self::MODE_SERVER;
        } else {
            $mode = $fallback ? self::MODE_VISITS : self::MODE_NONE;
        }

        $running = null;
        if (is_array($state['running'] ?? null) && isset($state['running']['task'])) {
            $since = (int) ($state['running']['since'] ?? 0);
            $running = [
                'task' => (string) $state['running']['task'],
                'since' => $since,
                // The lock is released when the process ends: a free lock means the task never finished.
                'interrupted' => $lockHeld === false || ($lockHeld === null && $now - $since > self::STUCK_AFTER)
            ];
        }

        $tolerance = $mode === self::MODE_SERVER ? self::TOLERANCE_SERVER : self::TOLERANCE_VISITS;
        $delay = 0;
        $failed = false;
        $list = [];
        foreach ($tasks as $name => $task) {
            $interval = max(1, (int) ($task['interval'] ?? 1)) * 60;
            $lastRun = (int) ($runs[$name] ?? 0);
            $result = is_array($results[$name] ?? null) ? $results[$name] : [];
            $next = $lastRun > 0 ? $lastRun + $interval : 0;
            // A task that never ran is due now: it was declared since the last run.
            $late = $lastRun > 0 ? max(0, $now - $next) : 0;
            $isRunning = $running !== null && $running['task'] === $name && !$running['interrupted'];
            if (($result['status'] ?? '') === CronRunner::FAILED) {
                $status = self::WARNING;
                $failed = true;
            } elseif ($isRunning) {
                $status = 'running';
            } elseif ($lastRun === 0) {
                $status = 'waiting';
            } elseif ($late > $tolerance) {
                $status = $mode === self::MODE_VISITS && $late <= self::LATE_WARNING ? self::NOTICE : self::WARNING;
            } else {
                $status = self::OK;
            }
            if ($late > $tolerance) {
                $delay = max($delay, $late);
            }
            $list[$name] = [
                'label' => (string) ($task['label'] ?? ''),
                'interval' => (int) ($task['interval'] ?? 1),
                'last_run' => $lastRun,
                'next_run' => $next,
                'delay' => $late > $tolerance ? $late : 0,
                'status' => $status,
                'result' => (string) ($result['status'] ?? ''),
                'seconds' => (float) ($result['seconds'] ?? 0),
                'error' => isset($result['error']) && $result['error'] !== null ? (string) $result['error'] : ''
            ];
        }

        if ($tasks === []) {
            [$status, $reason] = [self::NONE, 'no_tasks'];
        } elseif ($mode === self::MODE_NONE) {
            [$status, $reason] = [self::ERROR, 'no_runner'];
        } elseif ($running !== null && $running['interrupted']) {
            [$status, $reason] = [self::WARNING, 'interrupted'];
        } elseif ($failed) {
            [$status, $reason] = [self::WARNING, 'failed'];
        } elseif ($mode === self::MODE_VISITS && $lastServer > 0 && $now - $lastServer < CronFallback::MISSING_AFTER) {
            [$status, $reason] = [self::WARNING, 'server_stopped'];
        } elseif ($lastAutomatic === 0) {
            [$status, $reason] = [self::NOTICE, 'never'];
        } elseif ($mode === self::MODE_VISITS && $delay > self::LATE_WARNING) {
            [$status, $reason] = [self::WARNING, 'late'];
        } elseif ($mode === self::MODE_VISITS) {
            [$status, $reason] = [self::NOTICE, 'visits'];
        } elseif ($serverEvery > self::SERVER_SLOW) {
            [$status, $reason] = [self::NOTICE, 'server_slow'];
        } else {
            [$status, $reason] = [self::OK, 'server'];
        }

        return [
            'status' => $status,
            'reason' => $reason,
            'mode' => $mode,
            'last_automatic' => $lastAutomatic,
            'last_server' => $lastServer,
            'server_every' => $serverEvery,
            'delay' => $delay,
            'running' => $running,
            'tasks' => $list
        ];
    }

    /**
     * Command to give to the host, run every minute. The PHP is the one that
     * already runs the tasks, else the one of this site when it is found,
     * else the "php" of the path, which may be another version.
     *
     * @param array{version?:string,binary?:string}|null $commandLinePhp PHP of the last command line run.
     * @param string $siteBinary PHP_BINARY of the site (php-fpm under PHP-FPM).
     * @param string $binDir PHP_BINDIR of the site.
     * @param callable(string):?bool $exists Whether a file exists, null when open_basedir hides it.
     */
    public static function command(string $siteRoot, ?array $commandLinePhp, string $siteBinary, string $binDir, callable $exists): string
    {
        $php = self::phpBinary($commandLinePhp, $siteBinary, $binDir, $exists);

        return self::quote($php) . ' ' . self::quote(rtrim(str_replace('\\', '/', $siteRoot), '/') . '/bin/devcarl') . ' cron';
    }

    /**
     * A path as the shell of the server reads it: bare when it can be, else in single quotes.
     */
    public static function quote(string $path): string
    {
        return preg_match('~^[A-Za-z0-9_/.:+@%=-]+$~', $path) ? $path : "'" . str_replace("'", "'\\''", $path) . "'";
    }

    /**
     * @param array{version?:string,binary?:string}|null $commandLinePhp
     * @param callable(string):?bool $exists A hidden candidate is kept: it is where that PHP puts its command line.
     */
    public static function phpBinary(?array $commandLinePhp, string $siteBinary, string $binDir, callable $exists): string
    {
        $binary = (string) ($commandLinePhp['binary'] ?? '');
        if ($binary !== '' && !preg_match('/php-fpm|php-cgi/i', basename($binary))) {
            return $binary;
        }
        $candidates = [];
        // PHP-FPM: its command line PHP sits next to it (/opt/plesk/php/8.3/sbin/php-fpm => bin/php, /usr/sbin/php-fpm8.3 => /usr/bin/php8.3).
        if (preg_match('~^(.*)/sbin/php-fpm([0-9.]*)$~', str_replace('\\', '/', $siteBinary), $matches)) {
            $candidates[] = $matches[1] . '/bin/php' . $matches[2];
        }
        if ($binDir !== '') {
            $candidates[] = rtrim(str_replace('\\', '/', $binDir), '/') . '/php';
        }
        foreach ($candidates as $candidate) {
            if ($exists($candidate) !== false) {
                return $candidate;
            }
        }

        return 'php';
    }
}
