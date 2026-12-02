<?php

namespace DevCarl\Admin\Controllers;

use DevCarl\Admin\Services\TrashService;
use DevCarl\Common\Services\Csrf;

class TrashController extends Controller
{
    /**
     * Modules whose deletion lifecycle is managed by a dedicated interface, or
     * whose records are required for the administration to remain usable.
     */
    private const EXCLUDED_MODULES = [
        'media',
        'lang'
    ];

    /** @var TrashService */
    private $trashService;

    public function __construct($db)
    {
        parent::__construct($db);
        $this->trashService = new TrashService($db);
    }

    /**
     * Display the global trash and process restore/permanent-delete actions.
     *
     * @param string $action Action routed from the request.
     * @param string $display Unused system-route display parameter.
     */
    public function index($action = '', $display = '')
    {
        $modules = $this->getAllowedModules();

        if ($action !== '') {
            $this->handleAction($action, $modules);
        }

        $available = $this->pms_db !== false && $this->trashService->isAvailable();
        $entries = [];
        if ($available && $modules) {
            $entries = $this->trashService->listEntries(array_keys($modules));
            if (!is_array($entries) || $this->trashService->getLastError() !== '') {
                $entries = [];
                $this->appendServiceError();
            }
        }

        $this->viewData = array_merge($this->viewData, [
            'trashAvailable' => $available,
            'trashEntries' => $entries,
            'trashModules' => $modules,
            'csrf_token' => Csrf::generateToken()
        ]);

        $this->render('trash', 'system');
    }

    /**
     * Process one or several trash entries. All submitted identifiers are
     * resolved again server-side before checking module permissions.
     *
     * @param string $action Requested action.
     * @param array<string,object> $allowedModules Modules visible to the user.
     */
    private function handleAction($action, array $allowedModules)
    {
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
            http_response_code(405);
            exit('Method Not Allowed');
        }

        if (!Csrf::verifyToken('post')) {
            http_response_code(403);
            $_SESSION['msg_error'][] = $this->text(
                'BAD_TOKEN1',
                'The security token is invalid. Please try again.'
            );
            $this->redirect();
        }

        if (defined('PMS_DEMO') && PMS_DEMO == 1) {
            $_SESSION['msg_error'][] = 'This action is disabled in the demo mode';
            $this->redirect();
        }

        $operation = $this->normalizeAction($action);
        if ($operation === null || !$this->trashService->isAvailable()) {
            $_SESSION['msg_error'][] = $this->text(
                'TRASH_UNAVAILABLE',
                'The trash is currently unavailable.'
            );
            $this->redirect();
        }

        $ids = $this->normalizeIds(
            isset($_POST['id']) ? [$_POST['id']] : ($_POST['trash_items'] ?? [])
        );
        if (!$ids) {
            $_SESSION['msg_error'][] = $this->text(
                'TRASH_SELECT_ITEM',
                'Select at least one item.'
            );
            $this->redirect();
        }

        $userId = max(0, (int) ($_SESSION['user']['id'] ?? 0));
        $successCount = 0;
        $errorCount = 0;

        foreach ($ids as $trashId) {
            $entry = $this->trashService->find($trashId);
            $moduleName = is_array($entry) ? (string) ($entry['module'] ?? '') : '';

            if (
                $moduleName === ''
                || !isset($allowedModules[$moduleName])
                || !$this->adminContext->can($moduleName, 'delete')
            ) {
                $errorCount++;
                continue;
            }

            $success = $operation === 'restore'
                ? $this->trashService->restore($trashId, $userId)
                : $this->trashService->purge($trashId, $userId);

            if ($success) {
                $successCount++;
            } else {
                $errorCount++;
            }
        }

        if ($successCount > 0) {
            $key = $operation === 'restore'
                ? 'TRASH_RESTORE_SUCCESS'
                : 'TRASH_PURGE_SUCCESS';
            $fallback = $operation === 'restore'
                ? '%d item(s) restored successfully.'
                : '%d item(s) permanently deleted.';
            $_SESSION['msg_success'][] = $this->formatCountMessage(
                $this->text($key, $fallback),
                $successCount
            );
        }

        if ($errorCount > 0) {
            $serviceError = trim((string) $this->trashService->getLastError());
            $message = $this->formatCountMessage(
                $this->text(
                    'TRASH_ACTION_ERROR',
                    'The operation could not be completed for %d item(s).'
                ),
                $errorCount
            );
            if ($serviceError !== '') {
                $detail = $this->serviceErrorText($serviceError);
                if ($detail !== '') {
                    $message .= ' ' . $detail;
                }
            }
            $_SESSION['msg_error'][] = $message;
        }

        $this->redirect();
    }

    /**
     * @return array<string,object>
     */
    private function getAllowedModules()
    {
        $allowed = [];
        foreach ($this->adminContext->modules as $module) {
            $name = strtolower((string) ($module->name ?? ''));
            if (
                $name === ''
                || in_array($name, self::EXCLUDED_MODULES, true)
                || !$this->adminContext->can($name, 'delete')
            ) {
                continue;
            }
            $allowed[$name] = $module;
        }

        return $allowed;
    }

    /**
     * @return string|null
     */
    private function normalizeAction($action)
    {
        if (in_array($action, ['restore', 'restore_multi'], true)) {
            return 'restore';
        }
        if (in_array($action, ['purge', 'purge_multi'], true)) {
            return 'purge';
        }

        return null;
    }

    /**
     * @param mixed $values
     * @return int[]
     */
    private function normalizeIds($values)
    {
        if (!is_array($values)) {
            return [];
        }

        $ids = [];
        foreach (array_slice($values, 0, 1000) as $value) {
            if (
                (is_int($value) || is_string($value))
                && ctype_digit((string) $value)
                && (int) $value > 0
            ) {
                $ids[(int) $value] = (int) $value;
            }
        }

        return array_values($ids);
    }

    private function appendServiceError()
    {
        $message = $this->text(
            'TRASH_ACTION_ERROR',
            'The trash could not be loaded.'
        );
        $serviceError = trim((string) $this->trashService->getLastError());
        if ($serviceError !== '') {
            $detail = $this->serviceErrorText($serviceError);
            if ($detail !== '') {
                $message .= ' ' . $detail;
            }
        }
        $_SESSION['msg_error'][] = $message;
    }

    private function text($key, $fallback)
    {
        $value = $this->adminContext->texts[$key] ?? '';
        return is_string($value) && $value !== '' ? $value : $fallback;
    }

    private function formatCountMessage($message, $count)
    {
        $message = (string) $message;
        if (strpos($message, '%d') !== false) {
            return sprintf($message, (int) $count);
        }

        return $message . ' (' . (int) $count . ')';
    }

    private function serviceErrorText($error)
    {
        $keys = [
            'unavailable' => 'TRASH_UNAVAILABLE',
            'system_protected' => 'TRASH_PROTECTED',
            'home_protected' => 'TRASH_PROTECTED',
            'main_protected' => 'TRASH_PROTECTED',
            'self_protected' => 'TRASH_PROTECTED',
            'last_admin_protected' => 'TRASH_PROTECTED',
            'locked' => 'TRASH_LOCKED',
            'already_trashed' => 'TRASH_ALREADY',
            'item_missing' => 'TRASH_NOT_FOUND',
            'entry_missing' => 'TRASH_NOT_FOUND',
            'parent_trashed' => 'TRASH_PARENT_REQUIRED',
            'dependencies' => 'TRASH_DEPENDENCIES'
        ];
        if (!isset($keys[(string) $error])) {
            return '';
        }

        return $this->text($keys[(string) $error], 'The trash operation failed.');
    }

    private function redirect()
    {
        header('Location: module=trash', true, 303);
        exit;
    }
}
