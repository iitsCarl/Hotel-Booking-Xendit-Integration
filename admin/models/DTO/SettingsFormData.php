<?php

namespace DevCarl\Admin\Models\DTO;

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\UrlUtils;

final class SettingsFormData
{
    public $email;
    public $user;
    public $password;
    public $password2;
    public $config;
    public $brandingRemovals;

    public function __construct(array $values, array $currentConfig = [], $includeConfig = false)
    {
        $this->email = self::read($values, 'email');
        $this->user = self::read($values, 'user');
        $this->password = self::read($values, 'password', null, false);
        $this->password2 = self::read($values, 'password2', null, false);
        $this->config = $includeConfig ? self::buildConfig($values, $currentConfig) : [];
        $this->brandingRemovals = self::readList($values, 'branding_remove');
    }

    private static function buildConfig(array $values, array $currentConfig)
    {
        $post = static function ($key, $default = '') use ($values) {
            return self::read($values, $key, null, true, $default);
        };
        $boolean = static function ($key) use ($post) {
            return $post($key) === '1' ? 1 : 0;
        };
        $plain = static function ($key, $max = 500) use ($post) {
            $value = strip_tags($post($key));
            $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value);
            return mb_substr($value, 0, $max, 'UTF-8');
        };
        $secret = static function ($postKey, $configKey, $max = 16384) use ($values, $currentConfig) {
            $value = self::read($values, $postKey, $max, true);
            if ($value === '') {
                return (string) ($currentConfig[$configKey] ?? '');
            }
            return mb_substr(str_replace("\0", '', $value), 0, $max, 'UTF-8');
        };
        $optionalSetting = static function ($postKey, $configKey, $max = 500) use ($values, $currentConfig) {
            if (!array_key_exists($postKey, $values)) {
                return mb_substr((string) ($currentConfig[$configKey] ?? ''), 0, $max, 'UTF-8');
            }
            return self::read($values, $postKey, $max);
        };
        $canonicalUrl = $plain('canonical_url', 2048);
        $normalizedCanonicalUrl = UrlUtils::normalizeOrigin($canonicalUrl);

        return [
            'pms_site_title' => $plain('site_title', 150),
            'pms_canonical_url' => $normalizedCanonicalUrl !== '' ? $normalizedCanonicalUrl : $canonicalUrl,
            'pms_time_zone' => $post('time_zone'),
            'pms_date_format' => $plain('date_format', 50),
            'pms_time_format' => $plain('time_format', 50),
            'pms_currency_enabled' => $boolean('currency_enabled'),
            'pms_currency_pos' => $post('currency_pos'),
            'pms_lang_enabled' => $boolean('lang_enabled'),
            'pms_admin_lang_file' => basename($post('admin_lang_file')),
            'pms_template' => basename($post('template')),
            'pms_main_color' => strtolower($optionalSetting('main_color', 'pms_main_color', 32)),
            'pms_highlight_color' => strtolower($optionalSetting('highlight_color', 'pms_highlight_color', 32)),
            'pms_owner' => $plain('owner', 150),
            'pms_address' => $plain('address', 1000),
            'pms_phone' => $plain('phone', 50),
            'pms_mobile' => $plain('mobile', 50),
            'pms_email' => $post('email2'),
            'pms_db_name' => $post('db_name'),
            'pms_db_host' => $post('db_host'),
            'pms_db_port' => $post('db_port'),
            'pms_db_user' => $post('db_user'),
            'pms_db_pass' => $secret('db_pass', 'pms_db_pass'),
            'pms_sender_email' => $post('sender_email'),
            'pms_sender_name' => $plain('sender_name', 150),
            'pms_use_smtp' => $boolean('use_smtp'),
            'pms_smtp_security' => strtolower($post('smtp_security')),
            'pms_smtp_auth' => $boolean('smtp_auth'),
            'pms_smtp_host' => $post('smtp_host'),
            'pms_smtp_user' => $post('smtp_user'),
            'pms_smtp_pass' => $secret('smtp_pass', 'pms_smtp_pass'),
            'pms_smtp_port' => $post('smtp_port'),
            'pms_smtp_oauth' => $boolean('smtp_oauth'),
            'pms_oauth_client_id' => $plain('oauth_client_id', 500),
            'pms_oauth_tenant_id' => $plain('oauth_tenant_id', 500),
            'pms_oauth_client_secret' => $secret('oauth_client_secret', 'pms_oauth_client_secret'),
            'pms_oauth_refresh_token' => $secret('oauth_refresh_token', 'pms_oauth_refresh_token'),
            'pms_oauth_redirect_uri' => $post('oauth_redirect_uri'),
            'pms_enable_cookies_notice' => $boolean('enable_cookies_notice'),
            'pms_maintenance_mode' => $boolean('maintenance_mode'),
            'pms_maintenance_msg' => HtmlUtils::sanitizeRichText($post('maintenance_msg')),
            'pms_gmaps_api_key' => $plain('gmaps_api_key', 500),
            'pms_analytics_code' => mb_substr(str_replace("\0", '', $post('analytics_code')), 0, 20000, 'UTF-8'),
            'pms_captcha_pkey' => $plain('captcha_pkey', 500),
            'pms_captcha_skey' => $secret('captcha_skey', 'pms_captcha_skey', 500),
            'pms_search_enabled' => $boolean('pms_search_enabled')
        ];
    }

    private static function readList(array $values, $key)
    {
        $items = $values[$key] ?? [];
        if (!is_array($items)) {
            return [];
        }

        return array_values(array_filter(array_map(static function ($item) {
            return is_scalar($item) ? trim((string) $item) : '';
        }, $items), static function ($item) {
            return $item !== '';
        }));
    }

    private static function read(array $values, $key, $maxLength = null, $trim = true, $default = '')
    {
        $value = $values[$key] ?? $default;
        if (!is_scalar($value)) {
            $value = $default;
        }
        $value = (string) $value;
        if ($trim) {
            $value = trim($value);
        }
        return is_int($maxLength)
            ? mb_substr($value, 0, $maxLength, 'UTF-8')
            : $value;
    }
}
