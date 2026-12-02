<?php

namespace DevCarl\Admin\Controllers;

use DevCarl\Admin\Services\DiagnosticService;
use DevCarl\Common\Core\Extensions\CronFallback;
use DevCarl\Common\Core\Extensions\CronRunner;
use DevCarl\Common\Core\Extensions\ExtensionManager;
use DevCarl\Common\Services\Csrf;
use DevCarl\Common\Services\OptionStore;
use DevCarl\Common\Utils\DateUtils;

/**
 * Diagnostic of the site, for the administrators: the synchronisation (the
 * automatic tasks of the extensions), the versions, PHP, the database, the
 * server and the checks of the extensions, with a report to copy for a
 * request for help and a button that runs the tasks at once.
 */
class DiagnosticController extends Controller
{
    /** Path shown in place of the folder of the site on the demo. */
    private const DEMO_ROOT = '/path/to/site/';

    /** @var ExtensionManager|null */
    private $loaded;

    public function useLoadedExtensions(ExtensionManager $loaded): void
    {
        $this->loaded = $loaded;
    }

    /**
     * @param string $action "run" runs the automatic tasks (POST).
     * @param string $display Unused system-route display parameter.
     */
    public function index($action = '', $display = '')
    {
        if (($_SESSION['user']['type'] ?? '') !== 'administrator') {
            http_response_code(403);
            exit('Access denied');
        }
        if ($action === 'run') {
            $this->runTasks();
        }

        $demo = defined('PMS_DEMO') && PMS_DEMO == 1;
        // The demo is public: the folders of its server stay out of the page.
        $root = $demo ? self::DEMO_ROOT : SYSBASE;
        $service = new DiagnosticService($this->pms_db, $this->loaded, $this->adminContext->texts, time(), static function (int $timestamp, bool $timeOnly): string {
            return DateUtils::strftime($timeOnly ? PMS_TIME_FORMAT : PMS_DATE_FORMAT . ' ' . PMS_TIME_FORMAT, $timestamp);
        });
        $health = $service->sync($root);
        $sections = $service->sections($root, $this->adminContext);
        $siteUrl = (defined('HTTP') ? HTTP : 'https') . '://' . ($_SERVER['HTTP_HOST'] ?? '') . DOCBASE;
        $report = $service->report($health, $sections, $siteUrl);
        if ($demo) {
            $report = str_replace(SYSBASE, self::DEMO_ROOT, $report);
        }

        $this->viewData = array_merge($this->viewData, [
            'diagnostic' => $service,
            'health' => $health,
            'sections' => $sections,
            'report' => $report,
            'overall' => DiagnosticService::worst($health['status'], $sections),
            'csrf_token' => Csrf::generateToken()
        ]);
        $script = PMS_ADMIN_FOLDER . '/assets/js/diagnostic.js';
        $this->assets['assets_js'][] = DOCBASE . $script . '?v=' . (int) @filemtime(SYSBASE . $script);

        $this->render('diagnostic', 'system');
    }

    /**
     * Run every automatic task now, under the lock of "bin/devcarl cron".
     */
    private function runTasks(): void
    {
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
            http_response_code(405);
            exit('Method Not Allowed');
        }
        if (!Csrf::verifyToken('post')) {
            $_SESSION['msg_error'][] = $this->text('BAD_TOKEN1', 'The security token is invalid. Please try again.');
            $this->redirect();
        }
        if (defined('PMS_DEMO') && PMS_DEMO == 1) {
            $_SESSION['msg_error'][] = 'This action is disabled in the demo mode';
            $this->redirect();
        }
        if ($this->loaded === null || $this->pms_db === false) {
            $this->redirect();
        }

        $lock = @fopen(CronFallback::lockFile(), 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            if ($lock !== false) {
                fclose($lock);
            }
            $_SESSION['msg_error'][] = $this->text('DIAG_RUN_BUSY', 'The automatic tasks are already running. Try again in a minute.');
            $this->redirect();
        }
        // The page waits for the tasks: the reading of the calendars takes up to a minute.
        @set_time_limit(180);
        ignore_user_abort(true);
        session_write_close();
        try {
            $results = (new CronRunner($this->pms_db, $this->loaded->getRegistry(), new OptionStore($this->pms_db)))
                ->run(time(), CronRunner::SOURCE_MANUAL, true);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        session_start();

        $failed = array_keys($results, CronRunner::FAILED, true);
        if ($failed === []) {
            $_SESSION['msg_success'][] = $this->text('DIAG_RUN_DONE', 'The automatic tasks have run.');
        } else {
            $_SESSION['msg_error'][] = $this->text('DIAG_RUN_FAILED', 'Some automatic tasks failed: their message is in the list of the tasks.');
        }
        $this->redirect();
    }

    private function text(string $key, string $fallback): string
    {
        $value = $this->adminContext->texts[$key] ?? '';

        return is_string($value) && $value !== '' ? $value : $fallback;
    }

    private function redirect(): void
    {
        header('Location: module=diagnostic', true, 303);
        exit;
    }
}
