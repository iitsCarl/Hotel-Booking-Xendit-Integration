<?php

namespace DevCarl\Common\Core\Extensions;

use DevCarl\Common\Services\OptionStore;

/**
 * Runs the scheduled tasks declared by the loaded extensions whose interval
 * has elapsed. The start time of each run is kept in pm_option (scope _cron),
 * even when the task fails, so a failing task is not retried every minute.
 * The outcome of each task (scope _cron_result) and the task running
 * (state "running") are kept for the diagnostic screen.
 */
final class CronRunner
{
    public const RAN = 'ran';
    public const WAITING = 'waiting';
    public const FAILED = 'failed';

    /** Who started a run: the cron of the server, a request (CronFallback), an administrator. */
    public const SOURCE_SERVER = 'server';
    public const SOURCE_VISIT = 'visit';
    public const SOURCE_MANUAL = 'manual';

    /** State of the scheduled tasks: last runs by source, task running, PHP of the command line. */
    public const STATE_SCOPE = '_cron_state';

    /** Outcome of the last run of each task: status, start, duration, error. */
    public const RESULT_SCOPE = '_cron_result';

    /** Start of the last run of each task. */
    public const RUN_SCOPE = '_cron';

    /** Runs of the server closer than this are one run caught up twice, not its usual gap. */
    private const GAP_MIN = 30;

    /** Longest error message kept for a task. */
    private const ERROR_LENGTH = 300;

    /** @var mixed Database connection handed to the task handlers. */
    private $db;
    /** @var ExtensionRegistry */
    private $registry;
    /** @var OptionStore */
    private $options;

    /**
     * @param mixed $db
     */
    public function __construct($db, ExtensionRegistry $registry, OptionStore $options)
    {
        $this->db = $db;
        $this->registry = $registry;
        $this->options = $options;
    }

    /**
     * @param int $now Current timestamp.
     * @param string $source SOURCE_SERVER, SOURCE_VISIT or SOURCE_MANUAL.
     * @param bool $force Run every task, due or not (the button of the diagnostic screen).
     * @return array<string,string> Task name => RAN, WAITING or FAILED.
     */
    public function run(int $now, string $source = self::SOURCE_SERVER, bool $force = false): array
    {
        // A run, even with nothing due, tells that the scheduled tasks are alive (CronFallback).
        $this->options->set(self::STATE_SCOPE, 'last_run', $now);
        // The manual runs of the diagnostic screen do not count as automatic ones.
        $this->options->set(self::STATE_SCOPE, $source === self::SOURCE_MANUAL ? 'last_manual' : 'last_automatic', $now);
        $results = [];
        foreach ($this->registry->getCronTasks() as $name => $task) {
            $lastRun = (int) $this->options->get(self::RUN_SCOPE, $name, 0);
            if (!$force && $lastRun > 0 && $now - $lastRun < $task['interval'] * 60) {
                $results[$name] = self::WAITING;
                continue;
            }

            if (!$this->options->set(self::RUN_SCOPE, $name, $now)) {
                // Without a record of the run, the task would run on every call.
                $results[$name] = self::FAILED;
                continue;
            }

            // Left in place when the task stops the process: the diagnostic reports it as interrupted.
            $this->options->set(self::STATE_SCOPE, 'running', ['task' => $name, 'since' => time(), 'source' => $source]);
            $started = microtime(true);
            $error = null;
            try {
                [$class, $method] = $task['handler'];
                (new $class($this->db))->$method();
                $results[$name] = self::RAN;
            } catch (\Throwable $exception) {
                error_log("Scheduled task {$name} failed: " . $exception->getMessage());
                $results[$name] = self::FAILED;
                $error = mb_substr($exception->getMessage(), 0, self::ERROR_LENGTH);
            }
            $this->options->set(self::RESULT_SCOPE, $name, [
                'status' => $results[$name],
                'at' => $now,
                'seconds' => round(microtime(true) - $started, 1),
                'source' => $source,
                'error' => $error
            ]);
            $this->options->set(self::STATE_SCOPE, 'running', null);
        }

        return $results;
    }

    /**
     * Note a run started by the cron of the server ("php bin/devcarl cron"),
     * with the PHP that runs it, which the host may set apart from the site's.
     */
    public function recordCommandLine(int $now): void
    {
        // The usual gap between two runs: some hosts only allow a run every quarter of an hour, or every hour.
        $previous = (int) $this->options->get(self::STATE_SCOPE, 'last_command_line', 0);
        if ($previous > 0 && $now - $previous >= self::GAP_MIN) {
            $this->options->set(self::STATE_SCOPE, 'command_line_every', $now - $previous);
        }
        $this->options->set(self::STATE_SCOPE, 'last_command_line', $now);
        $this->options->set(self::STATE_SCOPE, 'command_line_php', ['version' => PHP_VERSION, 'binary' => PHP_BINARY]);
    }
}
