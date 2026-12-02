<?php

namespace DevCarl\Common\Services\Import;

use DevCarl\Admin\Services\SettingsValidator;
use DevCarl\Common\Utils\AuthUtils;
use DevCarl\Common\Utils\HtmlUtils;

/**
 * Conversions of the import of a DevCarl CMS 7 site, without database: what
 * changed between versions 7 and 8 in the texts, the pages, the passwords
 * and the settings. The schema of version 7 is a part of that of version 8:
 * the rest of its rows are taken as they are.
 */
final class Version7Rules
{
    /** Page models whose view of version 8 shows the text of the page as it is, without a column around it. */
    public const RAW_TEXT_MODELS = ['page', 'privacy'];

    /**
     * Settings of version 7 that version 8 keeps, without the PMS_ prefix. Those of the installation (database,
     * folders, address of the site), the maintenance mode and those version 7 does not have are left as they are.
     */
    public const SETTINGS = [
        'SITE_TITLE', 'OWNER', 'EMAIL', 'ADDRESS', 'PHONE', 'MOBILE', 'FAX',
        'TIME_ZONE', 'DATE_FORMAT', 'TIME_FORMAT', 'CURRENCY_ENABLED', 'CURRENCY_POS',
        'LANG_ENABLED', 'ADMIN_LANG_FILE', 'ENABLE_COOKIES_NOTICE', 'MAINTENANCE_MSG', 'SEARCH_ENABLED',
        'SENDER_EMAIL', 'SENDER_NAME', 'USE_SMTP', 'SMTP_SECURITY', 'SMTP_AUTH', 'SMTP_HOST', 'SMTP_USER', 'SMTP_PASS', 'SMTP_PORT',
        'GMAPS_API_KEY', 'ANALYTICS_CODE', 'CAPTCHA_PKEY', 'CAPTCHA_SKEY'
    ];

    /** Classes of Font Awesome that change the look of an icon: never the name of an icon. */
    private const ICON_MODIFIERS = [
        'fw', 'lg', 'sm', 'xs', 'xl', '2xs', '2xl', '1x', '2x', '3x', '4x', '5x', '6x', '7x', '8x', '9x', '10x', 'spin', 'spin-pulse',
        'spin-reverse', 'pulse', 'beat', 'fade', 'beat-fade', 'bounce', 'flip', 'shake', 'rotate-90', 'rotate-180', 'rotate-270', 'rotate-by',
        'flip-horizontal', 'flip-vertical', 'flip-both', 'stack', 'stack-1x', 'stack-2x', 'inverse', 'border', 'pull-left', 'pull-right',
        'ul', 'li', 'light', 'regular', 'solid', 'brands', 'thin', 'duotone', 'sharp', 'classic', 'icon-wrapper'
    ];
    /** Settings that are a switch, 0 or 1. */
    private const SWITCHES = ['CURRENCY_ENABLED', 'LANG_ENABLED', 'ENABLE_COOKIES_NOTICE', 'SEARCH_ENABLED', 'USE_SMTP', 'SMTP_AUTH'];
    /** Settings in plain text, without tags, with the length the settings screen keeps. */
    private const PLAIN = [
        'SITE_TITLE' => 150, 'OWNER' => 150, 'ADDRESS' => 1000, 'PHONE' => 50, 'MOBILE' => 50, 'FAX' => 50,
        'SENDER_NAME' => 150, 'GMAPS_API_KEY' => 500, 'CAPTCHA_PKEY' => 500
    ];
    /** Settings kept as they are written (accesses, keys, code), with the length the settings screen keeps. */
    private const RAW = ['SMTP_HOST' => 253, 'SMTP_USER' => 500, 'SMTP_PASS' => 16384, 'CAPTCHA_SKEY' => 500, 'ANALYTICS_CODE' => 20000];

    /**
     * Texts whose wording changed in version 8, with their wording in version 7 by language: a site that kept the
     * wording of version 7 receives the new one; a wording of its own is kept.
     */
    public const CHANGED_TEXTS = [
        'INVALID_RECAPTCHA' => ['en' => 'Invalid reCaptcha', 'fr' => 'reCaptcha incorrect'],
        'FORGOTTEN_PASSWORD' => ['en' => 'Forgot your password?'],
        'PREV' => ['en' => 'PREV', 'fr' => 'PREC'],
        'NEXT' => ['en' => 'NEXT', 'fr' => 'SUIV']
    ];

    /**
     * Text of a page of version 7 for version 8. Version 7 laid the text of a text page in a column of the
     * width of the page; version 8 shows it as the page builder wrote it, in its containers: a text without
     * container is put in one, as the page builder does, and any other text is kept.
     */
    public static function pageText(string $text, string $model): string
    {
        if (!in_array($model, self::RAW_TEXT_MODELS, true)) {
            return $text;
        }
        if (trim(html_entity_decode(strip_tags($text, '<img><iframe><video><embed><object><figure>'), ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t\n\r\0\x0B\xC2\xA0") === '') {
            return $text;
        }
        if (preg_match('/class\s*=\s*["\'](?:[^"\']*\s)?container(?:-fluid)?(?:\s[^"\']*)?["\']/i', $text) === 1) {
            return $text;
        }

        return '<div class="container"><div class="row"><div class="col col-12">' . $text . '</div></div></div>';
    }

    /**
     * Password hash of an account of version 7. The MD5 of the oldest versions is wrapped (OWASP "hash
     * wrapping"): the account signs in with its password, whose hash is then replaced. Other hashes are kept.
     */
    public static function password(string $hash): string
    {
        return preg_match('/^[a-f0-9]{32}$/i', $hash) === 1 ? AuthUtils::wrapLegacyMd5(strtolower($hash)) : $hash;
    }

    /**
     * Settings of version 7 to write in the configuration of this site, by key of the settings screen
     * (pms_site_title…), each cleaned and checked as the settings screen does: a value that would not pass
     * is left out, and this site keeps its own.
     *
     * @param array<string,string> $old Settings of version 7, names without the PMS_ prefix.
     * @param string[] $known Constants of the configuration of this site, with their PMS_ prefix.
     * @param string[] $adminLanguages Language files of the administration (en, fr…).
     * @return array<string,string>
     */
    public static function settings(array $old, array $known, array $adminLanguages): array
    {
        $settings = [];
        foreach (self::SETTINGS as $name) {
            if (!array_key_exists($name, $old) || !in_array('PMS_' . $name, $known, true)) {
                continue;
            }
            $value = self::setting($name, trim((string) $old[$name]), $adminLanguages);
            if ($value !== null) {
                $settings['pms_' . strtolower($name)] = $value;
            }
        }

        return $settings;
    }

    /**
     * @param string[] $adminLanguages
     */
    private static function setting(string $name, string $value, array $adminLanguages): ?string
    {
        if (in_array($name, self::SWITCHES, true)) {
            return in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true) ? '1' : '0';
        }
        if (isset(self::PLAIN[$name])) {
            return mb_substr((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', strip_tags($value)), 0, self::PLAIN[$name], 'UTF-8');
        }
        if (isset(self::RAW[$name])) {
            return mb_substr(str_replace("\0", '', $value), 0, self::RAW[$name], 'UTF-8');
        }
        switch ($name) {
            case 'TIME_ZONE':
                return in_array($value, timezone_identifiers_list(), true) ? $value : null;
            case 'DATE_FORMAT':
                return in_array($value, SettingsValidator::DATE_FORMATS, true) ? $value : null;
            case 'TIME_FORMAT':
                return in_array($value, SettingsValidator::TIME_FORMATS, true) ? $value : null;
            case 'CURRENCY_POS':
                return in_array($value, ['before', 'after'], true) ? $value : null;
            case 'EMAIL':
            case 'SENDER_EMAIL':
                return $value === '' || filter_var($value, FILTER_VALIDATE_EMAIL) !== false ? $value : null;
            case 'SMTP_PORT':
                return ctype_digit($value) && (int) $value >= 1 && (int) $value <= 65535 ? $value : null;
            case 'SMTP_SECURITY':
                return in_array(strtolower($value), ['', 'ssl', 'tls'], true) ? strtolower($value) : null;
            case 'ADMIN_LANG_FILE':
                // Version 7 named the file with or without its extension.
                $language = strtolower((string) preg_replace('/\.ini$/i', '', $value));
                return preg_match('/^[a-z]{2}$/', $language) === 1 && in_array($language, $adminLanguages, true) ? $language . '.ini' : null;
            case 'MAINTENANCE_MSG':
                // The template of version 7 escaped the quotes of its icon, which broke its class.
                return HtmlUtils::sanitizeRichText(str_replace('\\"', '"', $value));
        }

        return null;
    }

    /**
     * For each language of the old site, the language of this site whose rows give the rows the old site
     * lacks: the one with the same tag, else the main language of this site.
     *
     * @param array<int,string> $old Languages of the old site, id => tag.
     * @param array<int,string> $site Languages of this site, id => tag.
     * @return array<int,int> Id of the old site => id of this site.
     */
    public static function baseLanguages(array $old, array $site, int $siteMain): array
    {
        $byTag = [];
        foreach ($site as $id => $tag) {
            $byTag[strtolower($tag)] = (int) $id;
        }
        $base = [];
        foreach ($old as $id => $tag) {
            $base[(int) $id] = $byTag[strtolower($tag)] ?? $siteMain;
        }

        return $base;
    }

    /**
     * Rows of a table of texts of the imported site (pm_text by name, pm_email_content by name): every name
     * of this site in every language of the old site, with the value the old site gave it in that language,
     * else the value of this site in the language of base; a value of version 7 left as shipped takes the
     * new wording. The names only the old site has are kept, with new ids.
     *
     * @param array<int,array<string,mixed>> $siteRows Rows of this site: id, lang, name and the value columns.
     * @param array<int,array<string,mixed>> $oldRows Rows of the old site: lang, name and the value columns.
     * @param array<int,int> $base Id of a language of the old site => id of a language of this site.
     * @param array<int,string> $oldTags Id of a language of the old site => tag.
     * @param string[] $valueColumns Columns that hold the text (value; subject and content).
     * @param array<string,array<string,string>> $changed Name => tag => wording of version 7 replaced in version 8.
     * @return array<int,array<string,mixed>> Rows to write, with id, lang, name and the value columns.
     */
    public static function texts(array $siteRows, array $oldRows, array $base, array $oldTags, array $valueColumns, array $changed = []): array
    {
        $site = [];
        $ids = [];
        foreach ($siteRows as $row) {
            $site[(string) $row['name']][(int) $row['lang']] = $row;
            $ids[(string) $row['name']] = (int) $row['id'];
        }
        $old = [];
        foreach ($oldRows as $row) {
            $old[(string) $row['name']][(int) $row['lang']] = $row;
        }

        $rows = [];
        foreach ($site as $name => $byLanguage) {
            foreach ($base as $lang => $siteLang) {
                $row = ['id' => $ids[$name], 'lang' => $lang, 'name' => $name];
                $mine = $old[$name][$lang] ?? null;
                $tag = $oldTags[$lang] ?? '';
                $asShipped = $mine !== null && isset($changed[$name][$tag]) && trim((string) $mine[$valueColumns[0]]) === $changed[$name][$tag];
                $source = $mine !== null && !$asShipped ? $mine : ($byLanguage[$siteLang] ?? reset($byLanguage));
                foreach ($valueColumns as $column) {
                    $row[$column] = $source[$column] ?? null;
                }
                $rows[] = $row;
            }
        }
        $next = ($ids === [] ? 0 : max($ids)) + 1;
        foreach ($old as $name => $byLanguage) {
            if (isset($site[$name])) {
                continue;
            }
            foreach ($byLanguage as $lang => $mine) {
                if (!isset($base[$lang])) {
                    continue;
                }
                $row = ['id' => $next, 'lang' => $lang, 'name' => $name];
                foreach ($valueColumns as $column) {
                    $row[$column] = $mine[$column] ?? null;
                }
                $rows[] = $row;
            }
            $next++;
        }

        return $rows;
    }

    /**
     * Icons named in a text (fa-… classes of Font Awesome), without the classes that change their look.
     *
     * @return string[] Names without their fa- prefix.
     */
    public static function iconNames(string $text): array
    {
        if (strpos($text, 'fa-') === false) {
            return [];
        }
        preg_match_all('/(?<![A-Za-z0-9_-])fa-([a-z0-9][a-z0-9-]*[a-z0-9]|[a-z0-9])(?![A-Za-z0-9_-])/', $text, $found);

        return array_values(array_diff(array_unique($found[1]), self::ICON_MODIFIERS));
    }

    /**
     * Icons that a stylesheet of icons does not draw: the theme of version 8 draws a part of the icons of
     * Font Awesome, which version 7 drew all.
     *
     * @param string[] $names Names without their fa- prefix.
     * @return string[] Classes of the icons not drawn (fa-…), sorted.
     */
    public static function undrawnIcons(array $names, string $css): array
    {
        preg_match_all('/\.fa-([a-z0-9-]+)::?before\b/', $css, $drawn);
        $missing = array_values(array_diff(array_unique($names), $drawn[1]));
        sort($missing);

        return array_map(static function (string $name): string {
            return 'fa-' . $name;
        }, $missing);
    }

    /**
     * Free alias for a page of this site among those of the old site: the alias itself, else with -2, -3…
     *
     * @param string[] $taken Aliases of the pages of the old site in the same language.
     */
    public static function freeAlias(string $alias, array $taken): string
    {
        if (!in_array($alias, $taken, true)) {
            return $alias;
        }
        $n = 2;
        while (in_array($alias . '-' . $n, $taken, true)) {
            $n++;
        }

        return $alias . '-' . $n;
    }
}
