<?php

namespace DevCarl\Admin\Controllers;

use DevCarl\Common\Services\Csrf;
use DevCarl\Common\Services\Import\Version7Importer;
use DevCarl\Common\Services\Import\Version7Source;
use RuntimeException;

/**
 * Import of a DevCarl CMS 7 site, for the administrators: the folder of the
 * old site, what it holds, then the steps of the import, run one after the
 * other by the page (a step, or a slice of a long one, per request), and its
 * report. The old site is only read.
 */
class ImportController extends Controller
{
    /**
     * @param string $action analyse, start, step (JSON), cancel (POST).
     * @param string $display Unused system-route display parameter.
     */
    public function index($action = '', $display = '')
    {
        if (($_SESSION['user']['type'] ?? '') !== 'administrator') {
            http_response_code(403);
            exit('Access denied');
        }
        $importer = $this->pms_db instanceof \PDO ? new Version7Importer($this->pms_db, SYSBASE) : null;
        if ($importer === null) {
            http_response_code(500);
            exit('No database');
        }
        if ($action !== '') {
            $this->act($importer, $action);
        }

        $state = $importer->state();
        // A public demo shows the screen, never the folders of its server.
        $demo = defined('PMS_DEMO') && PMS_DEMO == 1;
        $this->viewData = array_merge($this->viewData, [
            'importState' => $state,
            'importReport' => $state === null ? $importer->report() : null,
            'importAnalysis' => $state === null ? ($_SESSION['import_v7_analysis'] ?? null) : null,
            'importCandidates' => $state === null && !$demo ? Version7Source::candidates(SYSBASE) : [],
            'importDemo' => $demo,
            'importSteps' => Version7Importer::STEPS,
            'csrf_token' => Csrf::generateToken()
        ]);
        $script = PMS_ADMIN_FOLDER . '/assets/js/import.js';
        $this->assets['assets_js'][] = DOCBASE . $script . '?v=' . (int) @filemtime(SYSBASE . $script);

        $this->render('import', 'system');
    }

    private function act(Version7Importer $importer, string $action): void
    {
        $json = $action === 'step';
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
            http_response_code(405);
            exit('Method Not Allowed');
        }
        if (!Csrf::verifyToken('post')) {
            $this->fail($json, $this->text('BAD_TOKEN1', 'The security token is invalid. Please try again.'));
        }
        if (defined('PMS_DEMO') && PMS_DEMO == 1) {
            $this->fail($json, 'This action is disabled in the demo mode');
        }

        try {
            switch ($action) {
                case 'analyse':
                    // A folder typed wins over a folder found beside this site.
                    $path = trim((string) ($_POST['path_other'] ?? ''));
                    $_SESSION['import_v7_analysis'] = $importer->analyse($path !== '' ? $path : (string) ($_POST['path'] ?? ''));
                    break;
                case 'start':
                    $analysis = $_SESSION['import_v7_analysis'] ?? null;
                    if (!is_array($analysis) || empty($_POST['confirm'])) {
                        $this->fail(false, $this->text('IMPORT_CONFIRM_MISSING', 'Tick the box to confirm that the content of this site is replaced.'));
                    }
                    $importer->start((string) $analysis['path']);
                    unset($_SESSION['import_v7_analysis']);
                    break;
                case 'step':
                    // The steps write files and accounts: the session must not hold the next request.
                    @set_time_limit(120);
                    session_write_close();
                    $result = $importer->next();
                    header('Content-Type: application/json; charset=UTF-8');
                    echo json_encode($result);
                    exit;
                case 'cancel':
                    $importer->cancel();
                    unset($_SESSION['import_v7_analysis']);
                    break;
                default:
                    $this->redirect();
            }
        } catch (RuntimeException $exception) {
            $this->fail($json, $this->reason($exception->getMessage()));
        }
        $this->redirect();
    }

    /**
     * The message of a reason of failure, in the language of the administration.
     */
    private function reason(string $reason): string
    {
        $messages = [
            'no_folder' => ['IMPORT_ERROR_NO_FOLDER', 'This folder does not exist on the server.'],
            'same_site' => ['IMPORT_ERROR_SAME_SITE', 'This folder is that of this site: give the folder of your version 7 site.'],
            'no_config' => ['IMPORT_ERROR_NO_CONFIG', 'No DevCarl CMS configuration file (config/config.php) in this folder.'],
            'no_database' => ['IMPORT_ERROR_NO_DATABASE', 'The configuration file of this site names no database.'],
            'database_unreachable' => ['IMPORT_ERROR_DATABASE', 'The database of this site cannot be reached with the access written in its configuration file.'],
            'not_devcarl' => ['IMPORT_ERROR_NOT_DEVCARL', 'The database of this site is not that of a DevCarl CMS site.'],
            'multiresorts_site' => ['IMPORT_ERROR_MULTIRESORTS', 'This is a Panda Multi Resorts site: import it with the import of Panda Multi Resorts, which also takes its hotels and bookings.'],
            'already_version_8' => ['IMPORT_ERROR_VERSION_8', 'This site already runs version 8 of DevCarl CMS.'],
            'busy' => ['IMPORT_ERROR_BUSY', 'The import is already running in another window.'],
            'no_import' => ['IMPORT_ERROR_NO_IMPORT', 'No import is running.'],
            'no_language' => ['IMPORT_ERROR_NO_LANGUAGE', 'The old site has no language.'],
            'content_failed' => ['IMPORT_ERROR_CONTENT', 'The content could not be imported: nothing was written. The error is in the log of the server.'],
            'files_failed' => ['IMPORT_ERROR_FILES', 'A file of the media could not be copied: check that the folder public/medias of this site is writable and that the hosting has space left, then resume.'],
            'settings_failed' => ['IMPORT_ERROR_SETTINGS', 'The settings could not be written: check that config/config.php is writable, then resume.'],
            'state_not_saved' => ['IMPORT_ERROR_STATE', 'The progress of the import could not be saved in the database.']
        ];
        [$key, $fallback] = $messages[$reason] ?? ['IMPORT_ERROR', 'The import failed.'];

        return $this->text($key, $fallback);
    }

    /**
     * @return never
     */
    private function fail(bool $json, string $message): void
    {
        if ($json) {
            http_response_code(409);
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['error' => $message]);
            exit;
        }
        $_SESSION['msg_error'][] = $message;
        $this->redirect();
    }

    private function text(string $key, string $fallback): string
    {
        $value = $this->adminContext->texts[$key] ?? '';

        return is_string($value) && $value !== '' ? $value : $fallback;
    }

    /**
     * @return never
     */
    private function redirect(): void
    {
        header('Location: module=import', true, 303);
        exit;
    }
}
