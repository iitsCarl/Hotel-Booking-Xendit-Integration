<?php

namespace DevCarl\Admin\Services;

use DevCarl\Common\Core\Extensions\CronFallback;
use DevCarl\Common\Core\Extensions\CronRunner;
use DevCarl\Common\Core\Extensions\ExtensionManager;
use DevCarl\Common\Core\Extensions\Hooks;
use DevCarl\Common\Core\Extensions\TaskHealth;
use DevCarl\Common\Core\Version;
use DevCarl\Common\Services\OptionStore;
use PDO;

/**
 * Checks of the diagnostic screen: the synchronisation (the scheduled tasks
 * of the extensions), the versions, PHP, the database and the server, then
 * the sections the extensions add through the filter "admin.diagnostics".
 *
 * A section is ['title' => string, 'icon' => Font Awesome name, 'items' => [
 * ['label' => string, 'value' => string, 'status' => ok|notice|warning|error|info,
 * 'detail' => string, 'time' => timestamp shown as a date and its age,
 * 'duration' => seconds written in place of %s in the value]]].
 * The service reads, and never writes: the manual run is the controller's.
 */
final class DiagnosticService
{
    public const INFO = 'info';

    /** PHP versions the core is tested with (README.md, CI). */
    public const PHP_MIN = '8.2';
    public const PHP_TESTED = '8.5';

    /** PHP extensions required by the core (composer.json). */
    public const PHP_EXTENSIONS = ['curl', 'dom', 'fileinfo', 'gd', 'mbstring', 'openssl', 'pdo', 'pdo_mysql'];

    /** Oldest database servers advised: utf8mb4 everywhere and the SQL the core writes. */
    public const MYSQL_MIN = '5.7';
    public const MARIADB_MIN = '10.3';

    /** Memory limit advised, in bytes. */
    public const MEMORY_MIN = 134217728;

    /** Order of the statuses, from the calmest. */
    private const SEVERITY = [self::INFO => 0, TaskHealth::NONE => 0, TaskHealth::OK => 1, TaskHealth::NOTICE => 2, TaskHealth::WARNING => 3, TaskHealth::ERROR => 4];

    /** @var PDO|false */
    private $db;
    /** @var ExtensionManager|null */
    private $extensions;
    /** @var array<string,string> */
    private $texts;
    /** @var int */
    private $now;
    /** @var callable(int,bool):string Date and time (false) or time alone (true) of a timestamp, in the formats of the site. */
    private $formatDate;

    /**
     * @param PDO|false $db
     * @param array<string,string> $texts Admin texts.
     * @param callable(int,bool):string|null $formatDate Formats of the site (PMS_DATE_FORMAT, PMS_TIME_FORMAT).
     */
    public function __construct($db, ?ExtensionManager $extensions, array $texts, int $now, ?callable $formatDate = null)
    {
        $this->db = $db;
        $this->extensions = $extensions;
        $this->texts = $texts;
        $this->now = $now;
        $this->formatDate = $formatDate ?? static function (int $timestamp, bool $timeOnly): string {
            return date($timeOnly ? 'H:i' : 'Y-m-d H:i', $timestamp);
        };
    }

    /**
     * Health of the scheduled tasks, with the labels of the tasks and the
     * command to give to the host.
     */
    public function sync(string $siteRoot): array
    {
        $registry = $this->extensions !== null ? $this->extensions->getRegistry() : null;
        $tasks = $registry !== null ? $registry->getCronTasks() : [];
        $state = $runs = $results = [];
        if ($this->db !== false) {
            $options = new OptionStore($this->db);
            $state = $options->all(CronRunner::STATE_SCOPE);
            $runs = $options->all(CronRunner::RUN_SCOPE);
            $results = $options->all(CronRunner::RESULT_SCOPE);
        }
        $health = TaskHealth::evaluate($tasks, $state, $runs, $results, $this->now, CronFallback::available(), self::lockHeld(CronFallback::lockFile()));
        foreach ($health['tasks'] as $name => $task) {
            $health['tasks'][$name]['label'] = $this->label($task['label'], $name);
        }
        if ($health['running'] !== null) {
            $health['running']['label'] = $health['tasks'][$health['running']['task']]['label'] ?? $health['running']['task'];
        }
        $commandLinePhp = is_array($state['command_line_php'] ?? null) ? $state['command_line_php'] : null;
        $health['php_server'] = $commandLinePhp;
        $health['command'] = TaskHealth::command($siteRoot, $commandLinePhp, PHP_BINARY, PHP_BINDIR, static function (string $path): ?bool {
            // open_basedir hides the folders of PHP from the site (Plesk): unknown, not absent.
            return self::outsideBaseDir($path, (string) ini_get('open_basedir')) ? null : @is_file($path);
        });

        return $health;
    }

    /**
     * @return array<int,array> Sections of the core, then of the extensions.
     */
    public function sections(string $siteRoot, $adminContext): array
    {
        $sections = [$this->versions(), $this->php(), $this->database(), $this->server($siteRoot)];
        $added = Hooks::filter('admin.diagnostics', [], $adminContext);

        return array_merge($sections, self::validSections(is_array($added) ? $added : []));
    }

    public function versions(): array
    {
        $items = [['label' => 'DevCarl CMS', 'value' => Version::CORE, 'status' => TaskHealth::OK]];
        foreach ($this->extensions !== null ? $this->extensions->listExtensions() : [] as $name => $extension) {
            $manifest = $extension['manifest'];
            $title = $manifest !== null ? (string) $manifest->title : (string) $name;
            $version = (string) ($extension['installed_version'] ?? ($manifest !== null ? $manifest->version : ''));
            switch ($extension['status']) {
                case ExtensionManager::STATUS_ENABLED:
                    $items[] = ['label' => $title, 'value' => $version, 'status' => TaskHealth::OK];
                    break;
                case ExtensionManager::STATUS_UPDATE_REQUIRED:
                    $items[] = ['label' => $title, 'value' => $version . ' → ' . $manifest->version, 'status' => TaskHealth::WARNING,
                        'detail' => $this->text('DIAG_EXT_UPDATE', 'An update is waiting: apply it in Extensions.')];
                    break;
                case ExtensionManager::STATUS_DISABLED:
                    $items[] = ['label' => $title, 'value' => $version . ' · ' . $this->text('DIAG_EXT_DISABLED', 'disabled'), 'status' => self::INFO];
                    break;
                case ExtensionManager::STATUS_NOT_INSTALLED:
                    $items[] = ['label' => $title, 'value' => $this->text('DIAG_EXT_NOT_INSTALLED', 'not installed'), 'status' => self::INFO];
                    break;
                case ExtensionManager::STATUS_INCOMPATIBLE:
                    $items[] = ['label' => $title, 'value' => $version, 'status' => TaskHealth::ERROR,
                        'detail' => $this->text('DIAG_EXT_INCOMPATIBLE', 'This extension does not support the installed version of DevCarl CMS or PHP.')];
                    break;
                default:
                    $items[] = ['label' => $title, 'value' => $version, 'status' => TaskHealth::ERROR,
                        'detail' => $this->text('DIAG_EXT_BROKEN', 'The files of this extension are missing or invalid.')];
            }
        }

        return ['title' => $this->text('DIAG_VERSIONS', 'Versions'), 'icon' => 'tag', 'items' => $items];
    }

    public function php(): array
    {
        $items = [self::phpVersionItem(PHP_VERSION, $this->texts)];

        $missing = array_values(array_filter(self::PHP_EXTENSIONS, static function (string $extension): bool {
            return !extension_loaded($extension);
        }));
        $items[] = $missing === []
            ? ['label' => $this->text('DIAG_PHP_EXTENSIONS', 'Required PHP extensions'), 'value' => $this->text('DIAG_ALL_PRESENT', 'all present'), 'status' => TaskHealth::OK,
                'detail' => implode(', ', self::PHP_EXTENSIONS)]
            : ['label' => $this->text('DIAG_PHP_EXTENSIONS', 'Required PHP extensions'), 'value' => sprintf($this->text('DIAG_MISSING', 'missing: %s'), implode(', ', $missing)),
                'status' => TaskHealth::ERROR, 'detail' => $this->text('DIAG_PHP_EXTENSIONS_HELP', 'Ask your host to turn them on for the PHP of the site.')];
        $items[] = extension_loaded('intl')
            ? ['label' => 'intl', 'value' => $this->text('DIAG_PRESENT', 'present'), 'status' => TaskHealth::OK]
            : ['label' => 'intl', 'value' => $this->text('DIAG_ABSENT', 'absent'), 'status' => TaskHealth::NOTICE,
                'detail' => $this->text('DIAG_INTL_HELP', 'Advised: dates are then written in the language of each page.')];

        $memory = self::bytes((string) ini_get('memory_limit'));
        $items[] = ['label' => $this->text('DIAG_MEMORY', 'Memory limit'), 'value' => (string) ini_get('memory_limit'),
            'status' => $memory !== -1 && $memory < self::MEMORY_MIN ? TaskHealth::NOTICE : TaskHealth::OK]
            + ($memory !== -1 && $memory < self::MEMORY_MIN ? ['detail' => $this->text('DIAG_MEMORY_LOW', '128 MB or more is advised.')] : []);
        $limits = array_filter([self::bytes((string) ini_get('upload_max_filesize')), self::bytes((string) ini_get('post_max_size'))], static function (int $bytes): bool {
            return $bytes > 0;
        });
        $upload = $limits !== [] ? min($limits) : 0;
        $items[] = ['label' => $this->text('DIAG_UPLOAD', 'Largest upload'), 'value' => $upload > 0 ? $this->size($upload) : (string) ini_get('upload_max_filesize'), 'status' => self::INFO];

        return ['title' => 'PHP', 'icon' => 'code', 'items' => $items];
    }

    /**
     * @param array<string,string> $texts
     */
    public static function phpVersionItem(string $version, array $texts): array
    {
        $text = static function (string $key, string $fallback) use ($texts): string {
            return isset($texts[$key]) && is_string($texts[$key]) && $texts[$key] !== '' ? $texts[$key] : $fallback;
        };
        $minor = implode('.', array_slice(explode('.', $version), 0, 2));
        $item = ['label' => $text('DIAG_PHP_VERSION', 'PHP version'), 'value' => $version];
        if (version_compare($minor, self::PHP_MIN, '<')) {
            return $item + ['status' => TaskHealth::ERROR, 'detail' => sprintf($text('DIAG_PHP_TOO_OLD', 'PHP %s or later is needed.'), self::PHP_MIN)];
        }
        if (version_compare($minor, self::PHP_TESTED, '>')) {
            return $item + ['status' => TaskHealth::NOTICE, 'detail' => sprintf($text('DIAG_PHP_UNTESTED', 'Newer than the versions tested (PHP %1$s to %2$s).'), self::PHP_MIN, self::PHP_TESTED)];
        }

        return $item + ['status' => TaskHealth::OK, 'detail' => sprintf($text('DIAG_PHP_SUPPORTED', 'Supported: PHP %1$s to %2$s.'), self::PHP_MIN, self::PHP_TESTED)];
    }

    public function database(): array
    {
        $title = $this->text('DIAG_DATABASE', 'Database');
        if ($this->db === false) {
            return ['title' => $title, 'icon' => 'database', 'items' => [
                ['label' => $title, 'value' => $this->text('DIAG_DB_UNAVAILABLE', 'The database cannot be read.'), 'status' => TaskHealth::ERROR]
            ]];
        }
        try {
            $version = (string) $this->db->query('SELECT VERSION()')->fetchColumn();
            $statement = $this->db->prepare(
                "SELECT TABLE_NAME, ENGINE, TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE :prefix AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME"
            );
            $statement->execute([':prefix' => 'pm\\_%']);
            $others = $narrow = [];
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $table) {
                if (strcasecmp((string) $table['ENGINE'], 'InnoDB') !== 0) {
                    $others[] = $table['TABLE_NAME'];
                }
                // The default of the database only matters for tables created without a character set: the tables tell.
                if (stripos((string) $table['TABLE_COLLATION'], 'utf8mb4') !== 0) {
                    $narrow[] = $table['TABLE_NAME'];
                }
            }
        } catch (\Throwable $exception) {
            return ['title' => $title, 'icon' => 'database', 'items' => [
                ['label' => $title, 'value' => $this->text('DIAG_DB_UNAVAILABLE', 'The database cannot be read.'), 'status' => TaskHealth::ERROR]
            ]];
        }

        $items = [self::databaseServerItem($version, $this->texts)];
        $items[] = $narrow === []
            ? ['label' => $this->text('DIAG_DB_CHARSET', 'Character set'), 'value' => 'utf8mb4', 'status' => TaskHealth::OK]
            : ['label' => $this->text('DIAG_DB_CHARSET', 'Character set'), 'value' => sprintf($this->text('DIAG_DB_NOT_UTF8MB4', 'not in utf8mb4: %s'), implode(', ', array_slice($narrow, 0, 10))),
                'status' => TaskHealth::WARNING, 'detail' => $this->text('DIAG_DB_CHARSET_HELP', 'utf8mb4 is needed for every language and for emoji.')];
        $items[] = $others === []
            ? ['label' => $this->text('DIAG_DB_ENGINE', 'Tables'), 'value' => $this->text('DIAG_DB_INNODB', 'all in InnoDB'), 'status' => TaskHealth::OK]
            : ['label' => $this->text('DIAG_DB_ENGINE', 'Tables'), 'value' => sprintf($this->text('DIAG_DB_NOT_INNODB', 'not in InnoDB: %s'), implode(', ', array_slice($others, 0, 10))),
                'status' => TaskHealth::WARNING, 'detail' => $this->text('DIAG_DB_INNODB_HELP', 'InnoDB keeps the links between the data (a booking and its rooms): ask your host or a developer to convert these tables.')];

        return ['title' => $title, 'icon' => 'database', 'items' => $items];
    }

    /**
     * @param string $version Answer of SELECT VERSION(): "8.0.36", "10.11.6-MariaDB-0+deb12u1".
     * @param array<string,string> $texts
     */
    public static function databaseServerItem(string $version, array $texts): array
    {
        $mariadb = stripos($version, 'mariadb') !== false;
        $number = preg_match('/^(\d+\.\d+(?:\.\d+)?)/', $version, $matches) ? $matches[1] : $version;
        $name = $mariadb ? 'MariaDB' : 'MySQL';
        $minimum = $mariadb ? self::MARIADB_MIN : self::MYSQL_MIN;
        $label = isset($texts['DIAG_DB_SERVER']) && $texts['DIAG_DB_SERVER'] !== '' ? $texts['DIAG_DB_SERVER'] : 'Server';
        if (version_compare($number, $minimum, '<')) {
            $format = isset($texts['DIAG_DB_TOO_OLD']) && $texts['DIAG_DB_TOO_OLD'] !== '' ? $texts['DIAG_DB_TOO_OLD'] : '%1$s %2$s or later is advised.';
            return ['label' => $label, 'value' => $name . ' ' . $number, 'status' => TaskHealth::WARNING, 'detail' => sprintf($format, $name, $minimum)];
        }

        return ['label' => $label, 'value' => $name . ' ' . $number, 'status' => TaskHealth::OK];
    }

    public function server(string $siteRoot): array
    {
        $root = rtrim(str_replace('\\', '/', $siteRoot), '/') . '/';
        $items = [[
            'label' => $this->text('DIAG_TIMEZONE', 'Time zone of the site'),
            'value' => date_default_timezone_get() . ' · ' . sprintf($this->text('DIAG_TIME_NOW', 'it is %s'), ($this->formatDate)($this->now, true)),
            'status' => self::INFO
        ]];
        $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        $items[] = ['label' => $this->text('DIAG_HTTPS', 'Secure connection (HTTPS)'), 'value' => $https ? $this->text('DIAG_YES', 'yes') : $this->text('DIAG_NO', 'no'),
            'status' => $https ? TaskHealth::OK : TaskHealth::WARNING]
            + ($https ? [] : ['detail' => $this->text('DIAG_HTTPS_HELP', 'Without HTTPS, browsers warn the visitors and online payments are refused.')]);

        $folders = [
            'config/config.php' => $root . 'config/config.php',
            'public/medias' => $root . 'public/medias',
            $this->text('DIAG_TEMP_FOLDER', 'temporary folder') => sys_get_temp_dir()
        ];
        $locked = [];
        foreach ($folders as $name => $path) {
            if (!@is_writable($path)) {
                $locked[] = $name;
            }
        }
        $items[] = $locked === []
            ? ['label' => $this->text('DIAG_WRITABLE', 'Writable files and folders'), 'value' => $this->text('DIAG_ALL_WRITABLE', 'all'), 'status' => TaskHealth::OK,
                'detail' => implode(', ', array_keys($folders))]
            : ['label' => $this->text('DIAG_WRITABLE', 'Writable files and folders'), 'value' => sprintf($this->text('DIAG_NOT_WRITABLE', 'not writable: %s'), implode(', ', $locked)),
                'status' => TaskHealth::WARNING, 'detail' => $this->text('DIAG_WRITABLE_HELP', 'The settings, the uploads and the automatic tasks write there: ask your host to give them to the user of the site.')];
        $fallback = defined('PMS_CRON_FALLBACK') && !PMS_CRON_FALLBACK
            ? [$this->text('DIAG_FALLBACK_OFF', 'turned off'), self::INFO]
            : (CronFallback::available() ? [$this->text('DIAG_FALLBACK_ON', 'possible'), TaskHealth::OK] : [$this->text('DIAG_FALLBACK_NO_FPM', 'not possible (PHP-FPM is needed)'), self::INFO]);
        $items[] = ['label' => $this->text('DIAG_FALLBACK', 'Tasks run by the visits'), 'value' => $fallback[0], 'status' => $fallback[1]];

        return ['title' => $this->text('DIAG_SERVER', 'Server'), 'icon' => 'server', 'items' => $items];
    }

    /**
     * Sections well formed, their texts as strings: an extension cannot break the screen.
     *
     * @param array<int,mixed> $sections
     * @return array<int,array>
     */
    public static function validSections(array $sections): array
    {
        $valid = [];
        foreach ($sections as $section) {
            if (!is_array($section) || !is_string($section['title'] ?? null) || trim($section['title']) === '' || !is_array($section['items'] ?? null)) {
                continue;
            }
            $items = [];
            foreach ($section['items'] as $item) {
                if (!is_array($item) || !is_string($item['label'] ?? null)) {
                    continue;
                }
                $status = (string) ($item['status'] ?? self::INFO);
                $items[] = [
                    'label' => $item['label'],
                    'value' => is_scalar($item['value'] ?? null) ? (string) $item['value'] : '',
                    'status' => isset(self::SEVERITY[$status]) ? $status : self::INFO,
                    'detail' => is_scalar($item['detail'] ?? null) ? (string) $item['detail'] : '',
                    'time' => isset($item['time']) && is_numeric($item['time']) ? (int) $item['time'] : 0,
                    'duration' => isset($item['duration']) && is_numeric($item['duration']) ? (int) $item['duration'] : null
                ];
            }
            $valid[] = [
                'title' => $section['title'],
                'icon' => is_string($section['icon'] ?? null) && preg_match('/^[a-z0-9-]{1,40}$/', $section['icon']) ? $section['icon'] : 'circle-info',
                'items' => $items
            ];
        }

        return $valid;
    }

    /**
     * The most serious status of the synchronisation and of the sections.
     */
    public static function worst(string $syncStatus, array $sections): string
    {
        $worst = $syncStatus;
        foreach ($sections as $section) {
            foreach ($section['items'] ?? [] as $item) {
                $status = (string) ($item['status'] ?? self::INFO);
                if ((self::SEVERITY[$status] ?? 0) > (self::SEVERITY[$worst] ?? 0)) {
                    $worst = $status;
                }
            }
        }

        return $worst;
    }

    /**
     * Headline and explanation of the synchronisation, by reason (TaskHealth).
     *
     * @return array{0:string,1:string}
     */
    public function headline(array $health): array
    {
        $running = $health['running']['label'] ?? '';
        switch ($health['reason']) {
            case 'no_tasks':
                return [$this->text('DIAG_SYNC_NONE', 'No automatic task is declared: there is nothing to synchronise.'), ''];
            case 'no_runner':
                return [$this->text('DIAG_SYNC_NO_RUNNER', 'The automatic tasks cannot run.'),
                    $this->text('DIAG_SYNC_NO_RUNNER_HELP', 'Your server does not run them, and they cannot run during the visits of the site here (turned off, or a hosting without PHP-FPM). Ask your host to run them: see the advanced configuration.')];
            case 'interrupted':
                return [sprintf($this->text('DIAG_SYNC_INTERRUPTED', 'The task “%s” stopped before its end.'), $running),
                    $this->text('DIAG_SYNC_INTERRUPTED_HELP', 'It runs again at its next turn. If it happens again, the error log of the server tells why (often a time or memory limit).')];
            case 'failed':
                return [$this->text('DIAG_SYNC_FAILED', 'An automatic task failed during its last run.'),
                    $this->text('DIAG_SYNC_FAILED_HELP', 'The other tasks go on. Its message is in the list below, and the details in the error log of the server.')];
            case 'server_stopped':
                return [sprintf($this->text('DIAG_SYNC_SERVER_STOPPED', 'Your server stopped running the automatic tasks %s ago.'), $this->duration($this->now - (int) $health['last_server'])),
                    $this->text('DIAG_SYNC_SERVER_STOPPED_HELP', 'The visits of the site took over, so nothing is lost. Check with your host that the scheduled task of the site still exists: see the advanced configuration.')];
            case 'never':
                return [$this->text('DIAG_SYNC_NEVER', 'The automatic tasks have not run yet.'),
                    $this->text('DIAG_SYNC_NEVER_HELP', 'They start with the next visit of the site. For a regular synchronisation, ask your host to run them: see the advanced configuration.')];
            case 'late':
                return [sprintf($this->text('DIAG_SYNC_LATE', 'The synchronisation is %s late.'), $this->duration((int) $health['delay'])),
                    $this->text('DIAG_SYNC_LATE_HELP', 'The tasks run when the site is visited, and it has had no visit since: they start again with the next one, yours included. A site without visitors takes no direct booking either, but the calendars of the platforms wait meanwhile: running the tasks by the server is better (advanced configuration).')];
            case 'visits':
                return [$this->text('DIAG_SYNC_VISITS', 'The automatic tasks run when the site is visited.'),
                    $this->text('DIAG_SYNC_VISITS_HELP', 'Everything works. For a perfectly regular synchronisation, ask your host to run them: see the advanced configuration.')];
            case 'server_slow':
                return [sprintf($this->text('DIAG_SYNC_SLOW', 'The automatic tasks run normally, every %s.'), $this->duration((int) $health['server_every'])),
                    $this->text('DIAG_SYNC_SLOW_HELP', 'Your host runs them less often than every minute, and the visits of the site fill the gaps. Every minute is better: see the advanced configuration.')];
            default:
                return [$this->text('DIAG_SYNC_OK', 'The automatic tasks run normally.'),
                    $this->text('DIAG_SYNC_OK_HELP', 'Your server runs them regularly.')];
        }
    }

    /**
     * A length of time in words: "45 s", "12 min", "3 h 05", "2 days".
     */
    public function duration(int $seconds): string
    {
        $seconds = max(0, $seconds);
        if ($seconds < 60) {
            return sprintf($this->text('DIAG_SECONDS', '%d s'), $seconds);
        }
        if ($seconds < 3600) {
            return sprintf($this->text('DIAG_MINUTES', '%d min'), intdiv($seconds, 60));
        }
        if ($seconds < 172800) {
            $minutes = intdiv($seconds % 3600, 60);
            return $minutes === 0
                ? sprintf($this->text('DIAG_HOURS', '%d h'), intdiv($seconds, 3600))
                : sprintf($this->text('DIAG_HOURS_MINUTES', '%1$d h %2$02d'), intdiv($seconds, 3600), $minutes);
        }

        return sprintf($this->text('DIAG_DAYS', '%d days'), intdiv($seconds, 86400));
    }

    /**
     * A moment as its date and time, with its age or its delay: "28/09/2026 14:32 (3 min ago)".
     */
    public function moment(int $timestamp): string
    {
        if ($timestamp <= 0) {
            return $this->text('DIAG_NEVER', 'never');
        }
        $date = date('Y-m-d', $timestamp) === date('Y-m-d', $this->now)
            ? sprintf($this->text('DIAG_TODAY_AT', 'today at %s'), ($this->formatDate)($timestamp, true))
            : ($this->formatDate)($timestamp, false);
        $gap = $this->now - $timestamp;

        return $date . ' (' . ($gap >= 0
            ? sprintf($this->text('DIAG_AGO', '%s ago'), $this->duration($gap))
            : sprintf($this->text('DIAG_IN', 'in %s'), $this->duration(-$gap))) . ')';
    }

    /**
     * The value of an item, with its duration and its moment.
     */
    public function itemValue(array $item): string
    {
        $value = (string) ($item['value'] ?? '');
        if (isset($item['duration']) && $item['duration'] !== null) {
            $value = strpos($value, '%s') !== false ? str_replace('%s', $this->duration((int) $item['duration']), $value) : trim($value . ' ' . $this->duration((int) $item['duration']));
        }
        if (!empty($item['time'])) {
            $value = trim($value . ' ' . $this->moment((int) $item['time']));
        }

        return $value;
    }

    /**
     * Plain text report of the diagnostic, to paste in a request for help.
     * It holds no password, key or address of the database.
     */
    public function report(array $health, array $sections, string $siteUrl): string
    {
        $status = function (string $value): string {
            $labels = [
                TaskHealth::OK => $this->text('DIAG_STATUS_OK', 'OK'),
                TaskHealth::NOTICE => $this->text('DIAG_STATUS_NOTICE', 'To know'),
                TaskHealth::WARNING => $this->text('DIAG_STATUS_WARNING', 'To check'),
                TaskHealth::ERROR => $this->text('DIAG_STATUS_ERROR', 'To fix')
            ];
            return isset($labels[$value]) ? '[' . $labels[$value] . '] ' : '';
        };
        [$headline, $help] = $this->headline($health);
        $lines = [
            $this->text('DIAG_REPORT_TITLE', 'Diagnostic of the site') . ' · ' . $siteUrl . ' · ' . date('Y-m-d H:i T', $this->now),
            '',
            '== ' . $this->text('DIAG_SYNC', 'Synchronisation'),
            $status($health['status']) . $headline,
            '- ' . $this->text('DIAG_RUN_BY', 'Run by') . ': ' . $this->runBy($health['mode']),
            '- ' . $this->text('DIAG_LAST_AUTOMATIC', 'Last automatic run') . ': ' . $this->moment((int) $health['last_automatic']),
            '- ' . $this->text('DIAG_DELAY', 'Delay') . ': ' . ($health['delay'] > 0 ? $this->duration((int) $health['delay']) : $this->text('DIAG_NO_DELAY', 'none'))
        ];
        if ($health['running'] !== null) {
            $lines[] = '- ' . $this->text('DIAG_RUNNING', 'Running now') . ': ' . $health['running']['label'] . ' (' . $this->moment((int) $health['running']['since']) . ')';
        }
        foreach ($health['tasks'] as $name => $task) {
            $lines[] = '- ' . $task['label'] . ' [' . $name . '] · ' . sprintf($this->text('DIAG_EVERY', 'every %s'), $this->duration($task['interval'] * 60))
                . ' · ' . $this->moment((int) $task['last_run']) . ' · ' . ($task['result'] !== '' ? $task['result'] : '-')
                . ($task['error'] !== '' ? ' · ' . $task['error'] : '');
        }
        $lines[] = '- ' . $this->text('DIAG_PHP_SERVER', 'PHP of the server') . ': '
            . (is_array($health['php_server']) ? ($health['php_server']['version'] ?? '') . ' (' . ($health['php_server']['binary'] ?? '') . ')' : $this->text('DIAG_NOT_SEEN', 'not seen yet'));
        $lines[] = '- ' . $this->text('DIAG_COMMAND', 'Command') . ': ' . $health['command'];
        foreach ($sections as $section) {
            $lines[] = '';
            $lines[] = '== ' . $section['title'];
            foreach ($section['items'] as $item) {
                $lines[] = '- ' . $status((string) $item['status']) . $item['label'] . ': ' . $this->itemValue($item)
                    . (($item['detail'] ?? '') !== '' ? ' · ' . $item['detail'] : '');
            }
        }

        return implode("\n", $lines) . "\n";
    }

    public function runBy(string $mode): string
    {
        switch ($mode) {
            case TaskHealth::MODE_SERVER:
                return $this->text('DIAG_RUN_BY_SERVER', 'the server');
            case TaskHealth::MODE_VISITS:
                return $this->text('DIAG_RUN_BY_VISITS', 'the visits of the site');
            default:
                return $this->text('DIAG_RUN_BY_NONE', 'nothing');
        }
    }

    /**
     * Whether open_basedir keeps a path out of reach of the site.
     */
    public static function outsideBaseDir(string $path, string $openBaseDir): bool
    {
        if (trim($openBaseDir) === '') {
            return false;
        }
        $path = str_replace('\\', '/', $path);
        foreach (explode(PATH_SEPARATOR, $openBaseDir) as $folder) {
            $folder = rtrim(str_replace('\\', '/', trim($folder)), '/');
            if ($folder !== '' && strpos($path . '/', $folder . '/') === 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether a run of the tasks holds the lock now, null when it cannot be told.
     */
    public static function lockHeld(string $lockFile): ?bool
    {
        if (!is_file($lockFile)) {
            return false;
        }
        $lock = @fopen($lockFile, 'c');
        if ($lock === false) {
            return null;
        }
        $free = flock($lock, LOCK_EX | LOCK_NB);
        if ($free) {
            flock($lock, LOCK_UN);
        }
        fclose($lock);

        return !$free;
    }

    /**
     * Bytes of a php.ini size ("128M"), -1 for no limit.
     */
    public static function bytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return -1;
        }
        $number = (int) $value;
        switch (strtolower(substr($value, -1))) {
            case 'g':
                return $number * 1073741824;
            case 'm':
                return $number * 1048576;
            case 'k':
                return $number * 1024;
            default:
                return $number;
        }
    }

    private function size(int $bytes): string
    {
        return $bytes >= 1048576
            ? sprintf($this->text('DIAG_MB', '%d MB'), (int) round($bytes / 1048576))
            : sprintf($this->text('DIAG_KB', '%d KB'), (int) round($bytes / 1024));
    }

    private function label(string $label, string $name): string
    {
        if (preg_match('/^\[([A-Z0-9_]+)\]$/', $label, $matches)) {
            return $this->text($matches[1], $name);
        }

        return $label !== '' ? $label : $name;
    }

    public function text(string $key, string $fallback): string
    {
        $value = $this->texts[$key] ?? '';

        return is_string($value) && $value !== '' ? $value : $fallback;
    }
}
