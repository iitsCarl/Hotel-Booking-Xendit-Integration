<?php

namespace DevCarl\Extensions\Multiresorts\Admin;

use DevCarl\Admin\Models\AdminContext;
use DevCarl\Common\Services\OptionStore;
use DevCarl\Extensions\Multiresorts\Import\Legacy\ImportReport;
use DevCarl\Extensions\Multiresorts\Import\Legacy\ImportWriter;
use DevCarl\Extensions\Multiresorts\Import\Legacy\LegacyImporter;
use DevCarl\Extensions\Multiresorts\Import\Legacy\LegacySource;
use DevCarl\Extensions\Multiresorts\Settings;
use PDO;
use RuntimeException;

/**
 * Progress of the import (POST /{admin}/xhr/mr_import, JSON body): each call
 * runs the next step of the import, or a batch of it, within a few seconds,
 * and tells where the import stands. The router has checked the session, the
 * CSRF token and the permission on the import module; this handler checks
 * that the user is an administrator and that the site is not the demo.
 */
final class ImportXhr
{
    public const NAME = 'mr_import';

    /** Seconds after which a long step pauses, well within the time of a request. */
    private const BUDGET = 8.0;

    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function handle(): void
    {
        $texts = AdminContext::get()->texts;
        $reply = static function (int $status, array $body): void {
            http_response_code($status);
            echo json_encode($body);
        };
        $error = static function (int $status, string $code, string $fallback, string $detail = '') use ($reply, $texts): void {
            $key = 'MR_IMPORT_ERROR_' . strtoupper($code);
            $reply($status, ['error' => ['code' => $code, 'message' => (string) ($texts[$key] ?? $texts[$code] ?? $fallback), 'detail' => $detail]]);
        };

        if (($_SESSION['user']['type'] ?? '') !== 'administrator') {
            $error(403, 'MR_ERROR_ACCESS', 'Access denied.');
            return;
        }
        if (defined('PMS_DEMO') && PMS_DEMO == 1) {
            $error(403, 'MR_ERROR_DEMO', 'Changes are disabled in the demo.');
            return;
        }
        $input = json_decode((string) file_get_contents('php://input'), true);
        $input = is_array($input) ? $input : [];
        $path = (string) (new OptionStore($this->db))->get(Settings::SCOPE, ImportScreen::SOURCE, '');
        if (($input['action'] ?? '') !== 'run' || $path === '') {
            $error(400, 'MR_ERROR_ACCESS', 'Access denied.');
            return;
        }

        // The importer relies on exceptions, which the connection of the site keeps silent.
        try {
            $db = new PDO('mysql:host=' . PMS_DB_HOST . ';port=' . (int) PMS_DB_PORT . ';dbname=' . PMS_DB_NAME . ';charset=utf8mb4', PMS_DB_USER, PMS_DB_PASS,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        } catch (\PDOException $exception) {
            $error(500, 'failed', 'The database of this site does not answer.');
            return;
        }
        $lock = 'mr_import_' . substr(md5((string) PMS_DB_NAME), 0, 16);
        $statement = $db->prepare('SELECT GET_LOCK(:name, 0)');
        $statement->execute([':name' => $lock]);
        if ((string) $statement->fetchColumn() !== '1') {
            $error(409, 'locked', 'An import is already running.');
            return;
        }
        if (function_exists('set_time_limit')) {
            @set_time_limit(120);
        }
        // A closed tab does not stop a step in its middle.
        ignore_user_abort(true);

        $step = null;
        try {
            $importer = new LegacyImporter(LegacySource::open($path), new ImportWriter($db, SYSBASE));
            $step = $importer->nextStep();
            if ($step === 'prepare' && empty($input['confirm'])) {
                $error(400, 'confirm', 'Tick the confirmation box before starting the import.');
                return;
            }
            if ($step !== null) {
                $importer->run($step, self::BUDGET);
            }
            $report = $importer->report();
            $reply(200, [
                'success' => true,
                'step' => $step,
                'complete' => $importer->complete(),
                'finished' => !empty($report['finished']),
                'states' => ImportReport::states($report),
                'progress' => $step !== null ? $importer->progress($step) : null
            ]);
        } catch (\Throwable $exception) {
            error_log('Multiresorts import, step ' . (string) $step . ': ' . $exception->getMessage());
            $code = $exception instanceof RuntimeException && preg_match('/^[a-z_]+$/', $exception->getMessage()) ? $exception->getMessage() : 'failed';
            $error(500, $code, 'The details are in the PHP error log.', $code === 'failed' ? mb_substr($exception->getMessage(), 0, 500) : '');
        } finally {
            $release = $db->prepare('SELECT RELEASE_LOCK(:name)');
            $release->execute([':name' => $lock]);
        }
    }
}
