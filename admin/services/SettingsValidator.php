<?php

namespace DevCarl\Admin\Services;

use DevCarl\Admin\Models\DTO\SettingsFormData;
use DevCarl\Common\Core\Database;
use DevCarl\Common\Utils\UrlUtils;

final class SettingsValidator
{
    /** Formats of the dates and of the times the settings screen offers. */
    public const DATE_FORMATS = ['%e %B %Y', '%B %e, %Y', '%b %e, %Y', '%A %e %B %Y', '%a %e %b %Y', '%Y-%m-%d', '%m/%d/%Y', '%d/%m/%Y'];
    public const TIME_FORMATS = ['%I:%M%P', '%R'];

    private $texts;

    public function __construct(array $texts)
    {
        $this->texts = $texts;
    }

    public function validate(SettingsFormData $data, $administrator)
    {
        $errors = $this->validateProfile($data);
        if ($administrator) {
            $errors = array_merge($errors, $this->validateConfig($data->config));
        }
        return $errors;
    }

    private function validateProfile(SettingsFormData $data)
    {
        $errors = [];
        if (!preg_match('/^[a-z0-9_.@-]{3,50}$/i', $data->user)) {
            $errors['user'] = $this->text('ALPHANUM_ONLY');
        }
        if (
            $data->password !== ''
            && (mb_strlen($data->password, 'UTF-8') < 12 || mb_strlen($data->password, 'UTF-8') > 1024)
        ) {
            $errors['password'] = $this->text('PASSWORD_TOO_SHORT');
        } elseif ($data->password !== $data->password2) {
            $errors['password'] = $this->text('PASSWORD_DONT_MATCH');
        }
        if (!filter_var($data->email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = $this->text('INVALID_EMAIL');
        }
        return $errors;
    }

    private function validateConfig(array $config)
    {
        $errors = [];

        $canonicalUrl = (string) ($config['pms_canonical_url'] ?? '');
        $canonicalOrigin = UrlUtils::normalizeOrigin($canonicalUrl);
        if ($canonicalUrl === '') {
            $errors['canonical_url'] = $this->text('REQUIRED_FIELD');
        } elseif ($canonicalOrigin === '' || !UrlUtils::isSecureOrigin($canonicalOrigin)) {
            $errors['canonical_url'] = $this->text('INVALID_SITE_URL');
        }
        if (!in_array($config['pms_time_zone'], \DateTimeZone::listIdentifiers(), true)) $errors['time_zone'] = $this->text('REQUIRED_FIELD');
        if (!in_array($config['pms_date_format'], self::DATE_FORMATS, true)) $errors['date_format'] = $this->text('REQUIRED_FIELD');
        if (!in_array($config['pms_time_format'], self::TIME_FORMATS, true)) $errors['time_format'] = $this->text('REQUIRED_FIELD');
        if (!in_array($config['pms_currency_pos'], ['before', 'after'], true)) $errors['currency_pos'] = $this->text('REQUIRED_FIELD');
        if (!preg_match('/^[a-z0-9_-]+$/i', $config['pms_template']) || !is_dir(SYSBASE . 'templates/' . $config['pms_template'])) $errors['template'] = $this->text('REQUIRED_FIELD');
        if ($config['pms_main_color'] !== '' && !preg_match('/^#[0-9a-f]{6}$/i', $config['pms_main_color'])) $errors['main_color'] = $this->text('BRANDING_INVALID_COLOR');
        if ($config['pms_highlight_color'] !== '' && !preg_match('/^#[0-9a-f]{6}$/i', $config['pms_highlight_color'])) $errors['highlight_color'] = $this->text('BRANDING_INVALID_COLOR');
        if (!preg_match('/^[a-z]{2}\.ini$/i', $config['pms_admin_lang_file']) || !is_file(SYSBASE . PMS_ADMIN_FOLDER . '/includes/langs/' . $config['pms_admin_lang_file'])) $errors['admin_lang_file'] = $this->text('REQUIRED_FIELD');
        if (!Database::isValidName($config['pms_db_name'])) $errors['db_name'] = $this->text('REQUIRED_FIELD');
        if (
            !filter_var($config['pms_db_host'], FILTER_VALIDATE_IP)
            && !preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/i', $config['pms_db_host'])
        ) $errors['db_host'] = $this->text('REQUIRED_FIELD');
        if (!ctype_digit($config['pms_db_port']) || (int) $config['pms_db_port'] < 1 || (int) $config['pms_db_port'] > 65535) $errors['db_port'] = $this->text('REQUIRED_FIELD');
        if ($config['pms_db_user'] === '' || mb_strlen($config['pms_db_user'], 'UTF-8') > 100) $errors['db_user'] = $this->text('REQUIRED_FIELD');
        if ($config['pms_db_pass'] === '') $errors['db_pass'] = $this->text('REQUIRED_FIELD');
        if ($config['pms_email'] !== '' && !filter_var($config['pms_email'], FILTER_VALIDATE_EMAIL)) $errors['email2'] = $this->text('INVALID_EMAIL');
        if ($config['pms_sender_email'] !== '' && !filter_var($config['pms_sender_email'], FILTER_VALIDATE_EMAIL)) $errors['sender_email'] = $this->text('INVALID_EMAIL');
        if (!in_array($config['pms_smtp_security'], ['', 'ssl', 'tls'], true)) $errors['smtp_security'] = $this->text('REQUIRED_FIELD');
        if (!ctype_digit($config['pms_smtp_port']) || (int) $config['pms_smtp_port'] < 1 || (int) $config['pms_smtp_port'] > 65535) $errors['smtp_port'] = $this->text('REQUIRED_FIELD');
        if (
            $config['pms_use_smtp'] === 1
            && (
                $config['pms_smtp_host'] === ''
                || mb_strlen($config['pms_smtp_host'], 'UTF-8') > 253
                || preg_match('/[\x00-\x20\x7F]/', $config['pms_smtp_host'])
            )
        ) {
            $errors['smtp_host'] = $this->text('REQUIRED_FIELD');
        }
        if ($config['pms_smtp_oauth'] === 1) {
            if (!preg_match('/^[a-z0-9.-]{1,255}$/i', $config['pms_oauth_tenant_id'])) {
                $errors['oauth_tenant_id'] = $this->text('REQUIRED_FIELD');
            }
            foreach (['pms_oauth_client_id', 'pms_oauth_client_secret', 'pms_oauth_refresh_token'] as $oauthField) {
                if ($config[$oauthField] === '') {
                    $errors[substr($oauthField, 4)] = $this->text('REQUIRED_FIELD');
                }
            }
        }
        if ($config['pms_oauth_redirect_uri'] !== '') {
            $oauthUri = filter_var($config['pms_oauth_redirect_uri'], FILTER_VALIDATE_URL);
            $oauthScheme = strtolower((string) parse_url($config['pms_oauth_redirect_uri'], PHP_URL_SCHEME));
            $oauthHost = strtolower((string) parse_url($config['pms_oauth_redirect_uri'], PHP_URL_HOST));
            $localOauthHost = in_array($oauthHost, ['localhost', '127.0.0.1', '::1'], true);
            if ($oauthUri === false || ($oauthScheme !== 'https' && !($oauthScheme === 'http' && $localOauthHost))) {
                $errors['oauth_redirect_uri'] = $this->text('REQUIRED_FIELD');
            }
        }
        return $errors;
    }

    private function text($key)
    {
        return (string) ($this->texts[$key] ?? $key);
    }
}
