<?php

namespace DevCarl\Admin\Controllers;

use DevCarl\Common\Core\Extensions\ExtensionException;
use DevCarl\Common\Core\Extensions\ExtensionManager;
use DevCarl\Common\Services\Csrf;
use DevCarl\Common\Services\OptionStore;

class ExtensionsController extends Controller
{
    private const ACTIONS = ['enable', 'disable', 'update'];

    private const SUCCESS_KEYS = [
        'enable' => ['EXTENSION_ENABLED', 'The extension has been enabled.'],
        'disable' => ['EXTENSION_DISABLED', 'The extension has been disabled.'],
        'update' => ['EXTENSION_UPDATED', 'The extension has been updated.']
    ];

    private const REASON_KEYS = [
        ExtensionException::MANIFEST => ['EXTENSION_ERROR_MANIFEST', 'The extension.json file is missing or invalid.'],
        ExtensionException::INCOMPATIBLE => ['EXTENSION_ERROR_INCOMPATIBLE', 'This extension does not support the installed version of DevCarl CMS or PHP.'],
        ExtensionException::CLASS_UNAVAILABLE => ['EXTENSION_ERROR_CLASS', 'The Extension class of this extension cannot be loaded.'],
        ExtensionException::REGISTRATION => ['EXTENSION_ERROR_REGISTRATION', 'The routes declared by this extension are invalid. Details are in the server error log.'],
        ExtensionException::MIGRATION => ['EXTENSION_ERROR_MIGRATION', 'A database migration of this extension failed. Details are in the server error log.'],
        ExtensionException::STORAGE => ['EXTENSION_ERROR_STORAGE', 'The extension tables are unavailable. Check that the database user may create tables.'],
        ExtensionException::NOT_INSTALLED => ['EXTENSION_ERROR_NOT_INSTALLED', 'This extension is not installed.'],
        ExtensionException::FILES_MISSING => ['EXTENSION_ERROR_FILES_MISSING', 'The files of this extension are missing.'],
        ExtensionException::UPDATE_REQUIRED => ['EXTENSION_ERROR_UPDATE_REQUIRED', 'This extension must be updated before it can be loaded.']
    ];

    /** @var ExtensionManager */
    private $manager;
    /** @var ExtensionManager|null Extensions loaded for the request, with their declarations. */
    private $loaded;

    public function __construct($db)
    {
        parent::__construct($db);
        $this->manager = new ExtensionManager($db);
    }

    public function useLoadedExtensions(ExtensionManager $loaded): void
    {
        $this->loaded = $loaded;
    }

    /**
     * List the extensions and process enable/disable/update requests.
     *
     * @param string $action Action routed from the request.
     * @param string $display Unused system-route display parameter.
     */
    public function index($action = '', $display = '')
    {
        if (($_SESSION['user']['type'] ?? '') !== 'administrator') {
            http_response_code(403);
            exit('Access denied');
        }

        if ($action !== '') {
            $this->handleAction($action);
        }

        $reasons = [];
        foreach (self::REASON_KEYS as $reason => $key) {
            $reasons[$reason] = $this->text($key[0], $key[1]);
        }

        $withSettings = [];
        foreach ($this->loaded !== null ? $this->loaded->getLoaded() : [] as $name => $extension) {
            if ($this->loaded->getRegistry()->getSettings($name) !== null) {
                $withSettings[] = $name;
            }
        }

        $this->viewData = array_merge($this->viewData, [
            'extensions' => $this->manager->listExtensions(),
            'extensionsWithSettings' => $withSettings,
            'extensionsAvailable' => $this->manager->isAvailable(),
            'extensionReasons' => $reasons,
            'csrf_token' => Csrf::generateToken()
        ]);

        $this->render('extensions', 'system');
    }

    /**
     * Settings of an enabled extension (module=extensions&view=settings&display={name}).
     *
     * @param string $action "save" when the form is submitted.
     * @param string $display Name of the extension.
     */
    public function settings($action = '', $display = '')
    {
        if (($_SESSION['user']['type'] ?? '') !== 'administrator') {
            http_response_code(403);
            exit('Access denied');
        }

        $name = (string) $display;
        $declared = $this->loaded !== null && $this->loaded->isLoaded($name)
            ? $this->loaded->getRegistry()->getSettings($name)
            : null;
        if ($declared === null) {
            $_SESSION['msg_error'][] = $this->text('EXTENSION_NO_SETTINGS', 'This extension has no settings.');
            $this->redirect();
        }

        $schema = $declared['schema'];
        $store = new OptionStore($this->pms_db);
        $values = $schema->values($store->all($name));
        $errors = [];
        $tabs = array_keys($schema->tabs());
        $activeTab = is_string($_POST['tab'] ?? null) && in_array($_POST['tab'], $tabs, true) ? $_POST['tab'] : $tabs[0];

        if ($action === 'save') {
            if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
                http_response_code(405);
                exit('Method Not Allowed');
            }
            if (!Csrf::verifyToken('post')) {
                $_SESSION['msg_error'][] = $this->text('BAD_TOKEN1', 'The security token is invalid. Please try again.');
            } elseif (defined('PMS_DEMO') && PMS_DEMO == 1) {
                $_SESSION['msg_error'][] = 'This action is disabled in the demo mode';
            } else {
                $read = $schema->read($_POST, $values);
                $values = $read['values'];
                foreach ($read['errors'] as $field => $key) {
                    $errors[$field] = $this->text($key, $key);
                }
                if ($errors === [] && $declared['validator'] !== null) {
                    [$class, $method] = $declared['validator'];
                    $found = class_exists($class) ? (new $class($this->pms_db))->$method($values) : [];
                    foreach (is_array($found) ? $found : [] as $field => $message) {
                        if (is_string($field) && is_string($message)) {
                            $errors[$field] = $this->label($message);
                        }
                    }
                }

                if ($errors === []) {
                    try {
                        foreach ($values as $field => $value) {
                            $store->set($name, $field, $value);
                        }
                        $_SESSION['msg_success'][] = $this->text('EXTENSION_SETTINGS_SAVED', 'The settings have been saved.');
                        header('Location: module=extensions&view=settings&display=' . rawurlencode($name) . '#' . rawurlencode($activeTab), true, 303);
                        exit;
                    } catch (\Throwable $exception) {
                        error_log('Extension settings not saved: ' . $exception->getMessage());
                        $_SESSION['msg_error'][] = $this->text('EXTENSION_SETTINGS_ERROR', 'The settings could not be saved.');
                    }
                } else {
                    $_SESSION['msg_error'][] = $this->text('FORM_ERRORS', 'The form contains errors.');
                }
            }
        }

        $title = $name;
        foreach ($this->manager->listExtensions() as $item) {
            if ($item['name'] === $name && $item['manifest']) {
                $title = $item['manifest']->title;
            }
        }

        $this->viewData = array_merge($this->viewData, [
            'extensionName' => $name,
            'extensionTitle' => $title,
            'settingsSchema' => $schema,
            'settingsValues' => $values,
            'settingsErrors' => $errors,
            'settingsTab' => $activeTab,
            'csrf_token' => Csrf::generateToken()
        ]);

        $this->render('extension_settings', 'system');
    }

    /**
     * Label or message given as plain text or "[TEXT_KEY]".
     */
    private function label(string $label): string
    {
        return preg_match('/^\[([A-Z0-9_]+)\]$/', $label, $match) ? $this->text($match[1], $match[1]) : $label;
    }

    private function handleAction($action)
    {
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
            http_response_code(405);
            exit('Method Not Allowed');
        }

        if (!Csrf::verifyToken('post')) {
            http_response_code(403);
            $_SESSION['msg_error'][] = $this->text('BAD_TOKEN1', 'The security token is invalid. Please try again.');
            $this->redirect();
        }

        if (defined('PMS_DEMO') && PMS_DEMO == 1) {
            $_SESSION['msg_error'][] = 'This action is disabled in the demo mode';
            $this->redirect();
        }

        $name = $_POST['extension'] ?? null;
        if (!in_array($action, self::ACTIONS, true) || !is_string($name) || $name === '') {
            $_SESSION['msg_error'][] = $this->text('EXTENSION_ACTION_ERROR', 'The extension could not be changed.');
            $this->redirect();
        }

        // Migrations may take a while: they are not cut by the time limit, nor by a page left or reloaded.
        ignore_user_abort(true);
        if (function_exists('set_time_limit')) {
            @set_time_limit(300);
        }
        try {
            $this->manager->{$action}($name);
            $_SESSION['msg_success'][] = $this->text(self::SUCCESS_KEYS[$action][0], self::SUCCESS_KEYS[$action][1]);
        } catch (ExtensionException $exception) {
            error_log('Extension ' . $action . ' failed: ' . $exception->getMessage());
            $key = self::REASON_KEYS[$exception->getReason()] ?? null;
            $message = $this->text('EXTENSION_ACTION_ERROR', 'The extension could not be changed.');
            if ($key !== null) {
                $message .= ' ' . $this->text($key[0], $key[1]);
            }
            $_SESSION['msg_error'][] = $message;
        }

        $this->redirect();
    }

    private function text($key, $fallback)
    {
        $value = $this->adminContext->texts[$key] ?? '';
        return is_string($value) && $value !== '' ? $value : $fallback;
    }

    private function redirect()
    {
        header('Location: module=extensions', true, 303);
        exit;
    }
}
