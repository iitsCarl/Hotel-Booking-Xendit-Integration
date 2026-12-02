<?php

namespace DevCarl\Admin\Controllers;

use DevCarl\Admin\Services\DashboardService;
use DevCarl\Admin\Services\DiagnosticService;
use DevCarl\Common\Core\Extensions\ExtensionManager;
use DevCarl\Common\Core\Extensions\TaskHealth;

class DashboardController extends Controller
{
    /** @var ExtensionManager|null Extensions loaded for the request. */
    private $extensions;

    public function useLoadedExtensions(ExtensionManager $loaded): void
    {
        $this->extensions = $loaded;
    }

    /**
     * Display the dashboard page.
     */
    public function index()
    {
        // Administrators are told when the synchronisation is not normal, with a link to the diagnostic.
        $this->viewData['syncAlert'] = null;
        if ($this->extensions !== null && $this->pms_db !== false && ($_SESSION['user']['type'] ?? '') === 'administrator') {
            $diagnostic = new DiagnosticService($this->pms_db, $this->extensions, $this->adminContext->texts, time());
            $health = $diagnostic->sync(SYSBASE);
            if (in_array($health['status'], [TaskHealth::NOTICE, TaskHealth::WARNING, TaskHealth::ERROR], true) && $health['reason'] !== 'server_slow') {
                [$headline, $help] = $diagnostic->headline($health);
                $this->viewData['syncAlert'] = ['status' => $health['status'], 'headline' => $headline, 'help' => $help];
            }
        }

        $service = new DashboardService($this->pms_db, $this->adminContext);
        $dashboard = $service->getData();

        $this->viewData['modulesData'] = $dashboard['modules'];
        $this->viewData['recentActivity'] = $dashboard['activity'];
        $this->viewData['drafts'] = $dashboard['drafts'];
        $this->viewData['recentMessages'] = $dashboard['messages'];
        $this->viewData['messagesVisible'] = $dashboard['messages_visible'];

        $dashboardJs = PMS_ADMIN_FOLDER . '/assets/js/dashboard.js';
        $this->assets['assets_js'][] = DOCBASE . $dashboardJs
            . '?v=' . (int) @filemtime(SYSBASE . $dashboardJs);

        $this->render('dashboard', 'system');
    }
}
