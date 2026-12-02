<?php

namespace DevCarl\Admin\Controllers;

use DevCarl\Admin\Models\SettingsModel;
use DevCarl\Admin\Models\DTO\SettingsFormData;
use DevCarl\Admin\Services\SettingsValidator;
use DevCarl\Common\Services\BrandingService;
use DevCarl\Common\Services\Csrf;

class SettingsController extends Controller
{
    protected $settingsModel;
    protected $brandingService;

    public function __construct($db)
    {
        parent::__construct($db);
        $this->settingsModel = new SettingsModel($db);
        $this->brandingService = BrandingService::current();
    }

    /**
     * Display the settings page.
     *
     */
    public function index()
    {
        $this->viewData['user_data'] = $_SESSION['user'];
        $this->viewData['config_tmp'] = $this->displayConfig($this->settingsModel->getConfig());
        $this->viewData['csrf_token'] = Csrf::generateToken();
        $this->viewData['branding_assets'] = $this->brandingService->getAssetStates();
        $this->viewData['branding_removals'] = [];
        $this->viewData['branding_template_colors'] = $this->brandingService->getTemplateColors();

        $this->assets['assets_css'][] = DOCBASE . 'common/js/plugins/validate-password/css/jquery.validate-password.css';
        $this->assets['assets_js'][] = DOCBASE . 'common/js/plugins/validate-password/js/jquery.validate-password.min.js';

        if(isset($_POST['edit_settings'])) $this->saveSettings();

        $this->render('settings', 'system', $this->viewData);
    }

    /**
     * Save the general settings.
     * 
     * This method handles saving configuration settings.
     *
     */
    public function saveSettings()
    {
        if (defined('PMS_DEMO') && PMS_DEMO == 1) {
            $_SESSION['msg_error'][] = 'This action is disabled in the demo mode';
            return;
        }

        $userId = $_SESSION['user']['id'];

        if (Csrf::verifyToken('post')) {
            $administrator = $_SESSION['user']['type'] == 'administrator';
            $formData = new SettingsFormData(
                $_POST,
                $administrator ? $this->settingsModel->getConfig() : [],
                $administrator
            );
            $validator = new SettingsValidator($this->adminContext->texts);
            $field_notice = $validator->validate($formData, $administrator);
            $config_tmp = $formData->config;

            if ($administrator) {
                foreach ($this->brandingService->validateUploads($_FILES) as $field => $textKey) {
                    $field_notice[$field] = (string) ($this->adminContext->texts[$textKey] ?? $textKey);
                }
            }

            // Checks if the user exists
            if ($this->pms_db !== false && $this->settingsModel->userExists($formData->user, $userId)) {
                $field_notice['user'] = $this->adminContext->texts['USER_EXISTS'];
            }

            if (count($field_notice) == 0) {

                // Test of the database connection with the new settings
                if ($administrator) {
                    $db_test = $this->settingsModel->testDbConnection($config_tmp);
                    if ($db_test === false) {
                        $_SESSION['msg_error'][] = $this->adminContext->texts['DATABASE_ERROR'];
                    } else {
                        // Removing of the previous error messages
                        if (is_array($_SESSION['msg_error'])) {
                            $key = array_search($this->adminContext->texts['DATABASE_ERROR'], $_SESSION['msg_error']);
                            if ($key !== false) unset($_SESSION['msg_error'][$key]);
                        }

                        // Update the configuration file
                        $config_updated = $this->settingsModel->updateConfigFile($config_tmp);
                        if ($config_updated) {
                            try {
                                if ($this->brandingService->saveAssets($_FILES, $formData->brandingRemovals)) {
                                    $_SESSION['msg_success'][] = $this->adminContext->texts['BRANDING_SAVED'];
                                }
                            } catch (\RuntimeException $exception) {
                                error_log('Branding assets could not be saved: ' . $exception->getMessage());
                                $_SESSION['msg_error'][] = $this->adminContext->texts['BRANDING_WRITE_ERROR'];
                            }
                            Csrf::rotateToken();
                            $_SESSION['msg_success'][] = $this->adminContext->texts['CONFIG_SAVED'];
                        } else {
                            $_SESSION['msg_notice'][] = $this->adminContext->texts['CONFIG_NOTICE'];
                        }
                    }
                }

                // Update the user information
                $data = [
                    'id' => $userId,
                    'login' => $formData->user,
                    'email' => $formData->email
                ];
                if ($formData->password != '') {
                    $data['pass'] = password_hash($formData->password, PASSWORD_DEFAULT);
                }

                if ($this->pms_db !== false && $this->settingsModel->updateUser($data)) {
                    $_SESSION['user']['email'] = $formData->email;
                    $_SESSION['user']['login'] = $formData->user;
                    $_SESSION['msg_success'][] = $this->adminContext->texts['PROFILE_SUCCESS'];
                }

                // Redirection
                header('Location: module=settings');
                exit;
            } else {
                $this->viewData['config_tmp'] = $this->displayConfig($config_tmp);
                $this->viewData['user_data'] = array_merge($_SESSION['user'], [
                    'email' => $formData->email,
                    'login' => $formData->user
                ]);
                $this->viewData['field_notice'] = $field_notice;
                $this->viewData['branding_assets'] = $this->brandingService->getAssetStates();
                $this->viewData['branding_removals'] = $formData->brandingRemovals;
                $_SESSION['msg_error'][] = $this->adminContext->texts['FORM_ERRORS'];
            }
        } else {
            $_SESSION['msg_error'][] = $this->adminContext->texts['BAD_TOKEN1'];
        }
    }

    /**
     * Keep sensitive settings out of the rendered form, including after validation errors.
     */
    private function displayConfig(array $config)
    {
        foreach ([
            'pms_db_pass',
            'pms_smtp_pass',
            'pms_oauth_client_secret',
            'pms_oauth_refresh_token',
            'pms_captcha_skey'
        ] as $secretKey) {
            if (array_key_exists($secretKey, $config)) {
                $config[$secretKey] = '';
            }
        }

        return $config;
    }

}
