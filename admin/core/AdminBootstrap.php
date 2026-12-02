<?php

namespace DevCarl\Admin\Core;

use DevCarl\Admin\Models\AdminContext;
use DevCarl\Common\Services\AuthHandler;
use DevCarl\Common\Core\Bootstrap;

class AdminBootstrap extends Bootstrap
{
    /**
     * Initialize the admin bootstrap process.
     */
    public function init()
    {
        parent::init();
        $this->checkAuthentication();

        if (!headers_sent()) {
            header('Cache-Control: no-store, private');
            header('Pragma: no-cache');
        }

        $installed = $this->checkSetup();
        AdminContext::get($this->getDb(), $this->langManager, $installed, $this->extensions);
        $this->defineLocaleConstants();
    }

    /**
     * Check if the user is authenticated and handle redirection or error accordingly.
     */
    private function checkAuthentication()
    {
        $module = $this->getCurrentModule();

        if ($module === 'setup') {
            if (!$this->checkSetup()) {
                return;
            }

            $this->denyAccess();
        }

        if ($module === 'login') {
            return;
        }

        /*if (AuthHandler::isAuthenticated() && !$this->getCurrentModule() && !Utils::isXhr()) {
            header('Location: ' . DOCBASE . PMS_ADMIN_FOLDER . '/module=dashboard');
            exit;
        }*/

        if (!AuthHandler::isAuthenticated()) {
            if ($this->isAjaxRequest()) {
                http_response_code(401);
                header('Content-Type: application/json');
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Authentication required'
                ]);
                exit;
            } else {
                $returnTo = $this->buildReturnTo();
                $location = DOCBASE . PMS_ADMIN_FOLDER . '/module=login';
                if ($returnTo !== '') {
                    $location .= '&return_to=' . rawurlencode($returnTo);
                }
                header('Location: ' . $location);
                exit;
            }
        }

        if (!AuthHandler::validateAdminSession($this->getDb())) {
            // A customer of the site (not an account of the administration): the login page says why, instead
            // of a blank page. An account of the administration whose session failed is refused, never sent
            // back to the login page, which would send it to the dashboard again.
            if (!AuthHandler::isAdmin() && !$this->isAjaxRequest()) {
                header('Location: ' . DOCBASE . PMS_ADMIN_FOLDER . '/module=login&no_access=1');
                exit;
            }
            $this->denyAccess();
        }
    }

    /**
     * Retrieve the current module from the URL parameters.
     *
     * @return string|null The current module name, or null if not set.
     */
    private function getCurrentModule()
    {
        $module = $_GET['module'] ?? null;
        return is_string($module) && preg_match('/^[a-z][a-z0-9_]*$/i', $module)
            ? strtolower($module)
            : null;
    }

    /**
     * Check if the current request is an AJAX request.
     *
     * @return bool True if the request is AJAX, false otherwise.
     */
    private function isAjaxRequest()
    {
        return isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    }

    /**
     * Preserve navigation only. Actions and POST data must never be replayed.
     */
    private function buildReturnTo()
    {
        $module = $_GET['module'] ?? null;
        if (!is_string($module)
            || !preg_match('/^[a-z][a-z0-9_]*$/i', $module)
            || in_array(strtolower($module), ['login', 'setup'], true)
        ) {
            return '';
        }

        $target = ['module' => strtolower($module)];
        foreach (['view', 'display'] as $key) {
            $value = $_GET[$key] ?? null;
            if (is_string($value) && preg_match('/^[a-z][a-z0-9_]*$/i', $value)) {
                $target[$key] = strtolower($value);
            }
        }
        $id = $_GET['id'] ?? null;
        if (is_scalar($id) && ctype_digit((string) $id) && (int) $id > 0) {
            $target['id'] = (int) $id;
        }

        $json = json_encode($target, JSON_UNESCAPED_SLASHES);
        return is_string($json)
            ? rtrim(strtr(base64_encode($json), '+/', '-_'), '=')
            : '';
    }

    private function denyAccess()
    {
        http_response_code(403);

        if ($this->isAjaxRequest()) {
            header('Content-Type: application/json');
            echo json_encode([
                'status' => 'error',
                'message' => 'Access denied'
            ]);
        } else {
            echo 'Access denied';
        }
        exit;
    }
}
