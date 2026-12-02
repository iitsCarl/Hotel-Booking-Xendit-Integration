<?php

namespace DevCarl\Extensions\Multiresorts\Admin;

use DevCarl\Admin\Controllers\ModuleController;
use DevCarl\Common\Services\Csrf;
use DevCarl\Common\Services\OptionStore;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Extensions\Multiresorts\Demo\NewSite;
use DevCarl\Extensions\Multiresorts\Import\Legacy\ImportReport;
use DevCarl\Extensions\Multiresorts\Import\Legacy\ImportWriter;
use DevCarl\Extensions\Multiresorts\Import\Legacy\LegacyImporter;
use DevCarl\Extensions\Multiresorts\Import\Legacy\LegacySource;
use DevCarl\Extensions\Multiresorts\Settings;
use PDO;
use RuntimeException;

/**
 * Import of a legacy Panda Multi Resorts site (module=legacy_import&view=list),
 * for the administrators: the folder of the old site, what it holds, the
 * progress of the import (ImportXhr) and its report.
 */
class ImportScreen extends ModuleController
{
    /** Option (scope multiresorts) keeping the folder of the old site. */
    public const SOURCE = 'import_source';

    public function __construct($db, $modulePath = null)
    {
        parent::__construct($db, $modulePath);
        $this->assets['assets_js'][] = UrlUtils::extensionAsset('multiresorts', 'js/admin-import.js');
    }

    public function list($action = '', $display = '')
    {
        if (($_SESSION['user']['type'] ?? '') !== 'administrator') {
            http_response_code(403);
            exit('Access denied');
        }
        if (in_array($action, ['analyse', 'forget'], true)) {
            $this->act($action);
            header('Location: module=legacy_import&view=list', true, 303);
            exit;
        }
        $store = new OptionStore($this->pms_db);
        $path = (string) $store->get(Settings::SCOPE, self::SOURCE, '');
        $report = $store->get(Settings::SCOPE, LegacyImporter::REPORT, []);
        $report = is_array($report) ? $report : [];
        $state = !empty($report['finished']) ? 'finished' : (!empty($report['steps']) ? 'paused' : ($path !== '' ? 'ready' : 'new'));

        $inventory = [];
        $replaced = [];
        $sourceTitle = (string) ($report['source']['title'] ?? '');
        // The import replaces the content of the site: before it starts, a site that has its own is told where to import.
        $problem = ($state === 'new' || $state === 'ready') && !NewSite::check($this->pms_db) ? 'site_has_content' : null;
        if ($state === 'ready' && $problem === null) {
            try {
                $source = LegacySource::open($path);
                $importer = new LegacyImporter($source, new ImportWriter($this->pms_db, SYSBASE, true));
                $inventory = $importer->inventory();
                $sourceTitle = (string) $source->setting('SITE_TITLE', '');
                $problem = $importer->targetProblem();
                $replaced = $importer->replaced();
            } catch (RuntimeException $exception) {
                // The old site moved or its database no longer answers since the analysis.
                $problem = $exception->getMessage();
            }
        }

        $groups = $state === 'new' || $state === 'ready' ? [] : ImportReport::groups($report);
        // The folders of the server are not shown to the visitors of the demo.
        $demo = defined('PMS_DEMO') && PMS_DEMO == 1;
        $this->viewData = array_merge($this->viewData, [
            'importState' => $state,
            'importPath' => $path,
            'importSiteRoot' => $demo ? '/…' : rtrim(str_replace('\\', '/', SYSBASE), '/'),
            'importCandidates' => $state === 'new' && !$demo ? self::candidates() : [],
            'importSourceTitle' => $sourceTitle,
            'importInventory' => $inventory,
            'importReplaced' => $replaced,
            'importProblem' => $problem,
            'importSteps' => ImportReport::states($report),
            'importTotals' => ImportReport::totals($report),
            'importGroups' => $groups,
            'importRooms' => $this->roomTitles($groups),
            'importFinished' => (int) ($report['finished'] ?? 0),
            'importXhr' => DOCBASE . PMS_ADMIN_FOLDER . '/xhr/' . ImportXhr::NAME,
            'csrf_token' => Csrf::generateToken()
        ]);
        $this->render('list', 'module', $this->module->name);
    }

    public function form($action = '', $display = '')
    {
        header('Location: module=legacy_import&view=list', true, 303);
        exit;
    }

    /**
     * Analysis of a folder (kept when it holds a legacy site), or forgetting it before the import.
     */
    private function act(string $action): void
    {
        $texts = $this->adminContext->texts ?? [];
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST' || !Csrf::verifyToken('post')) {
            $_SESSION['msg_error'][] = $texts['BAD_TOKEN1'] ?? 'The security token is invalid.';
            return;
        }
        if (defined('PMS_DEMO') && PMS_DEMO == 1) {
            $_SESSION['msg_error'][] = $texts['MR_ERROR_DEMO'] ?? 'This action is disabled in the demo mode';
            return;
        }
        $store = new OptionStore($this->pms_db);
        $report = $store->get(Settings::SCOPE, LegacyImporter::REPORT, []);
        if (!empty($report['steps'])) {
            // Once started, the import goes on with the same site.
            return;
        }
        if ($action === 'forget') {
            $store->delete(Settings::SCOPE, self::SOURCE);
            return;
        }
        if (!NewSite::check($this->pms_db)) {
            $_SESSION['msg_error'][] = $texts['MR_IMPORT_ERROR_SITE_HAS_CONTENT'] ?? 'This site has its own content: import into a new installation.';
            return;
        }
        $path = rtrim(str_replace('\\', '/', trim((string) ($_POST['path'] ?? ''))), '/');
        $error = self::check($path);
        if ($error !== null) {
            $_SESSION['msg_error'][] = $texts['MR_IMPORT_ERROR_' . strtoupper($error)] ?? $error;
            return;
        }
        $store->set(Settings::SCOPE, self::SOURCE, $path);
    }

    /**
     * Why a folder cannot be imported, or null.
     */
    public static function check(string $path): ?string
    {
        if ($path === '' || strpos($path, "\0") !== false || strlen($path) > 1000) {
            return 'no_config';
        }
        $real = realpath($path);
        if ($real !== false && rtrim(str_replace('\\', '/', $real), '/') === rtrim(str_replace('\\', '/', (string) realpath(SYSBASE)), '/')) {
            return 'same_site';
        }
        try {
            $source = LegacySource::open($path);
        } catch (RuntimeException $exception) {
            return $exception->getMessage();
        }

        // Panda Multi Resorts and Panda Resort, a site of one hotel without the table of the hotels, both have rooms and bookings.
        return $source->hasTable('pm_room') && $source->hasTable('pm_booking') ? null : 'not_multiresorts';
    }

    /**
     * Folders beside this site, or in it, that hold the config file of a legacy site.
     *
     * @return string[]
     */
    private static function candidates(): array
    {
        $root = rtrim(str_replace('\\', '/', SYSBASE), '/');
        $found = [];
        foreach ([dirname($root) . '/*/common/config.php', dirname($root) . '/*/*/common/config.php', $root . '/*/common/config.php'] as $pattern) {
            foreach (glob($pattern, GLOB_NOSORT) ?: [] as $file) {
                $folder = str_replace('\\', '/', dirname($file, 2));
                if ($folder !== $root && is_readable($file)) {
                    $found[$folder] = true;
                }
            }
        }
        $folders = array_keys($found);
        sort($folders);

        return array_slice($folders, 0, 10);
    }

    /**
     * Titles of the rooms the notes are about.
     *
     * @return array<int,string>
     */
    private function roomTitles(array $groups): array
    {
        $ids = [];
        foreach ($groups as $group) {
            foreach ($group['items'] as $item) {
                if (isset($item['room']) && (int) $item['room'] > 0) {
                    $ids[(int) $item['room']] = true;
                }
            }
        }
        if ($ids === []) {
            return [];
        }
        $params = [':lang' => (int) (defined('PMS_DEFAULT_LANG') ? PMS_DEFAULT_LANG : 0)];
        $in = [];
        foreach (array_keys($ids) as $i => $id) {
            $in[] = ':r' . $i;
            $params[':r' . $i] = $id;
        }
        $statement = $this->pms_db->prepare('SELECT r.id, r.title, h.title FROM pm_room r LEFT JOIN pm_hotel h ON h.id = r.id_hotel AND h.lang = r.lang
            WHERE r.lang = :lang AND r.id IN (' . implode(', ', $in) . ')');
        $titles = [];
        if ($statement !== false && $statement->execute($params)) {
            foreach ($statement->fetchAll(PDO::FETCH_NUM) as [$id, $room, $hotel]) {
                $titles[(int) $id] = trim($room . ($hotel ? ' (' . $hotel . ')' : ''));
            }
        }

        return $titles;
    }
}
