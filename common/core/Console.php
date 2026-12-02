<?php

namespace DevCarl\Common\Core;

use DevCarl\Common\Core\Extensions\CronRunner;
use DevCarl\Common\Core\Extensions\ExtensionException;
use DevCarl\Common\Core\Extensions\ExtensionManager;
use DevCarl\Common\Services\DemoVisitors;
use DevCarl\Common\Services\Import\Version7Importer;
use DevCarl\Common\Services\OptionStore;

/**
 * Commands of bin/devcarl, for deployments and scheduled tasks.
 */
final class Console
{
    private const HELP = <<<'TXT'
Usage: php bin/devcarl <command> [arguments]

  extension:list               List the extensions and their status
  extension:enable <name>      Install or update an extension, then enable it
  extension:update <name>      Apply the pending migrations of an extension
  extension:update --all       Update every extension awaiting its update
  extension:disable <name>     Stop loading an extension (its data is kept)
  cron                         Run the scheduled tasks that are due (every minute)
  demo:reset                   Public demo only: remove what its visitors created (every night)
  import:v7 <folder>           What a DevCarl CMS 7 site installed in a folder holds, for its import
  import:v7 <folder> --run     Replace the content of this site by that of the DevCarl CMS 7 site

TXT;

    /** @var mixed */
    private $db;
    /** @var ExtensionManager */
    private $manager;
    /** @var resource */
    private $out;
    /** @var resource */
    private $err;
    /** @var string */
    private $lockFile;

    /**
     * @param mixed $db Database connection.
     * @param ExtensionManager $manager Extensions booted for the command.
     * @param resource $out
     * @param resource $err
     */
    public function __construct($db, ExtensionManager $manager, $out, $err, string $lockFile)
    {
        $this->db = $db;
        $this->manager = $manager;
        $this->out = $out;
        $this->err = $err;
        $this->lockFile = $lockFile;
    }

    /**
     * @param string[] $argv Command line arguments, script name first.
     * @return int Exit code.
     */
    public function run(array $argv): int
    {
        $command = (string) ($argv[1] ?? 'help');
        $argument = (string) ($argv[2] ?? '');

        switch ($command) {
            case 'extension:list':
                return $this->listExtensions();
            case 'extension:enable':
            case 'extension:disable':
            case 'extension:update':
                return $this->changeExtension(substr($command, strlen('extension:')), $argument);
            case 'cron':
                return $this->cron();
            case 'demo:reset':
                return $this->resetDemo();
            case 'import:v7':
                return $this->importVersion7($argument, in_array('--run', $argv, true));
            case 'help':
            case '--help':
                fwrite($this->out, self::HELP);
                return 0;
            default:
                fwrite($this->err, "Unknown command: {$command}\n\n" . self::HELP);
                return 1;
        }
    }

    private function listExtensions(): int
    {
        $extensions = $this->manager->listExtensions();
        if ($extensions === []) {
            fwrite($this->out, "No extension found.\n");
            return 0;
        }

        foreach ($extensions as $name => $extension) {
            $manifest = $extension['manifest'];
            fwrite($this->out, sprintf(
                "%-24s %-10s %-16s%s\n",
                $name,
                $manifest ? $manifest->version : '-',
                $extension['status'],
                $extension['reason'] !== null ? ' (' . $extension['reason'] . ')' : ''
            ));
        }

        return 0;
    }

    private function changeExtension(string $action, string $name): int
    {
        if ($name === '') {
            fwrite($this->err, "Missing extension name.\n");
            return 1;
        }

        $names = [$name];
        if ($action === 'update' && $name === '--all') {
            $names = [];
            foreach ($this->manager->listExtensions() as $extensionName => $extension) {
                if ($extension['status'] === ExtensionManager::STATUS_UPDATE_REQUIRED) {
                    $names[] = $extensionName;
                }
            }
            $this->manager->ensureSchema();
        }

        $status = 0;
        foreach ($names as $extensionName) {
            try {
                $this->manager->{$action}($extensionName);
                fwrite($this->out, "{$extensionName}: {$action} done\n");
            } catch (ExtensionException $exception) {
                fwrite($this->err, "{$extensionName}: {$action} failed ({$exception->getReason()}): {$exception->getMessage()}\n");
                $status = 1;
            }
        }
        if ($names === []) {
            fwrite($this->out, "Every extension is up to date.\n");
        }

        return $status;
    }

    /**
     * Public demo (PMS_DEMO): the rows its visitors created, and the drafts
     * of its public account. Refused on any other site.
     */
    private function resetDemo(): int
    {
        if (!defined('PMS_DEMO') || PMS_DEMO != 1 || !$this->db instanceof \PDO) {
            fwrite($this->err, "This site is not a public demo (PMS_DEMO): nothing is removed.\n");
            return 1;
        }

        foreach (DemoVisitors::reset($this->db, time()) as $table => $count) {
            fwrite($this->out, "{$table}: {$count}\n");
        }

        return 0;
    }

    /**
     * Import of a DevCarl CMS 7 site installed in a folder: what it holds, then, with --run, every step of the
     * import. Refused on a public demo.
     */
    private function importVersion7(string $path, bool $run): int
    {
        if ($path === '' || $path === '--run') {
            fwrite($this->err, "Missing folder of the DevCarl CMS 7 site.\n");
            return 1;
        }
        if (!$this->db instanceof \PDO || (defined('PMS_DEMO') && PMS_DEMO == 1)) {
            fwrite($this->err, "No import on this site.\n");
            return 1;
        }
        $importer = new Version7Importer($this->db, SYSBASE);
        try {
            $analysis = $importer->analyse($path);
        } catch (\RuntimeException $exception) {
            fwrite($this->err, "The site cannot be read: {$exception->getMessage()}\n");
            return 1;
        }
        fwrite($this->out, 'Site: ' . $analysis['title'] . ' (' . implode(', ', $analysis['languages']) . ")\n");
        foreach ($analysis['counts'] + ['files' => $analysis['files']] as $name => $count) {
            fwrite($this->out, sprintf("  %-10s %d\n", $name, $count));
        }
        if ($analysis['unknown_tables'] !== []) {
            fwrite($this->out, 'Not imported: ' . implode(', ', $analysis['unknown_tables']) . "\n");
        }
        $replaced = $analysis['replaced'];
        fwrite($this->out, "Replaced on this site: {$replaced['pages']} pages, {$replaced['articles']} articles, {$replaced['widgets']} widgets, {$replaced['forms']} forms.\n");
        if (!$run) {
            fwrite($this->out, "Add --run to import.\n");
            return 0;
        }

        try {
            // An import of the same site stopped on the way resumes where it stopped.
            $state = $importer->state();
            if ($state === null || realpath((string) $state['path']) !== realpath($path)) {
                $importer->start($path);
            }
            $importer->run(function (array $result): void {
                fwrite($this->out, sprintf("%-9s %s%s\n", $result['step'], $result['progress'], $result['done'] ? '' : ' …'));
            });
        } catch (\RuntimeException $exception) {
            fwrite($this->err, "The import stopped: {$exception->getMessage()}. Run the command again to resume.\n");
            return 1;
        }
        $report = $importer->report() ?? ['counts' => [], 'notes' => []];
        foreach ($report['counts'] as $name => $count) {
            fwrite($this->out, sprintf("  %-10s %d\n", $name, $count));
        }
        foreach ($report['notes'] as $note) {
            fwrite($this->out, '  ' . $note[0] . ': ' . $note[1] . (isset($note[2]) ? ' ' . $note[2] : '') . "\n");
        }

        return 0;
    }

    private function cron(): int
    {
        $lock = @fopen($this->lockFile, 'c');
        if ($lock === false) {
            fwrite($this->err, "Unable to open the cron lock file.\n");
            return 1;
        }
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            fwrite($this->out, "Scheduled tasks are already running.\n");
            return 0;
        }

        try {
            $runner = new CronRunner($this->db, $this->manager->getRegistry(), new OptionStore($this->db));
            $runner->recordCommandLine(time());
            $results = $runner->run(time());
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        foreach ($results as $name => $result) {
            fwrite($this->out, "{$name}: {$result}\n");
        }

        return in_array(CronRunner::FAILED, $results, true) ? 1 : 0;
    }
}
