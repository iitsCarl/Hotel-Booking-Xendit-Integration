<?php

namespace DevCarl\Common\Models;

class LangManager
{
    /**
     * Locale as setlocale() and the formats of PHP want it: "ar-SA", as a
     * language tag is written, becomes "ar_SA" (setlocale refuses the hyphen,
     * and the dates fell back to English).
     */
    public static function normalizeLocale(string $locale): string
    {
        return (string) preg_replace('/^([a-z]{2,3})-([a-z]{2}|[0-9]{3})(?=$|[.@])/i', '$1_$2', trim($locale));
    }

    protected $pms_db;

    public $env_variables = [];
    public $default_env_variables = [];
    public $languages = [];

    /**
     * Constructor to initialize the language manager.
     *
     * @param Database $db The database connection object.
     */
    public function __construct($db)
    {
        $this->pms_db = $db;

        // Default environment variables for language and currency settings
        $this->default_env_variables = [
            'currency_code' => 'USD',
            'currency_sign' => '$',
            'currency_rate' => 1,
            'locale' => 'en_GB',
            'rtl_dir' => false,
            'lang_id' => 2,
            'lang_tag' => 'en'
        ];
        $this->env_variables = $this->default_env_variables;

        $this->handleLanguageSettings();
    }

    /**
     * Handles the language settings by fetching languages from the database.
     * Updates environment variables based on the main language.
     *
     */
    private function handleLanguageSettings()
    {
        if ($this->pms_db !== false) {
            $result_lang = $this->pms_db->query(
                'SELECT
                    l.id AS lang_id,
                    l.title,
                    l.tag,
                    l.locale,
                    l.rtl,
                    l.main,
                    lf.id AS file_id,
                    lf.file
                FROM pm_lang l
                LEFT JOIN pm_lang_file lf ON lf.id = (
                    SELECT lf2.id
                    FROM pm_lang_file lf2
                    WHERE lf2.id_item = l.id
                        AND lf2.checked = 1
                        AND lf2.type = \'image\'
                        AND lf2.file != \'\'
                    ORDER BY lf2.rank, lf2.id
                    LIMIT 1
                )
                WHERE l.checked = 1
                ORDER BY l.rank, l.id'
            );
            if ($result_lang !== false) {
                foreach ($result_lang as $row) {
                    $lang_tag = strtolower(trim((string) $row['tag']));
                    $locale = self::normalizeLocale((string) $row['locale']);
                    if (
                        !preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})?$/i', $lang_tag)
                        || !preg_match('/^[a-z0-9_.@-]{2,20}$/i', $locale)
                    ) {
                        continue;
                    }

                    if ((int) $row['main'] === 1) {
                        $this->default_env_variables['lang_id'] = (int) $row['lang_id'];
                        $this->default_env_variables['lang_tag'] = $lang_tag;
                        $this->default_env_variables['locale'] = $locale;
                        $this->default_env_variables['rtl_dir'] = (int) $row['rtl'] === 1;
                    }

                    $filename = basename((string) ($row['file'] ?? ''));
                    $row['file'] = !empty($row['file_id']) && $filename !== ''
                        ? DOCBASE . 'medias/lang/big/' . (int) $row['file_id'] . '/' . $filename
                        : '';
                    $row['lang_id'] = (int) $row['lang_id'];
                    $row['rtl'] = (int) $row['rtl'] === 1;
                    $row['locale'] = $locale;
                    $row['tag'] = $lang_tag;
                    $this->languages[$lang_tag] = $row;
                }
            }

            if (
                !empty($this->languages)
                && !isset($this->languages[$this->default_env_variables['lang_tag']])
            ) {
                $fallback = reset($this->languages);
                $this->default_env_variables['lang_id'] = $fallback['lang_id'];
                $this->default_env_variables['lang_tag'] = $fallback['tag'];
                $this->default_env_variables['locale'] = $fallback['locale'];
                $this->default_env_variables['rtl_dir'] = $fallback['rtl'];
            }
        }

        // Update environment variables with the default language settings
        $this->env_variables['lang_id'] = $this->default_env_variables['lang_id'];
        $this->env_variables['lang_tag'] = $this->default_env_variables['lang_tag'];
        $this->env_variables['locale'] = $this->default_env_variables['locale'];
        $this->env_variables['rtl_dir'] = $this->default_env_variables['rtl_dir'];
    }

    /**
     * Get active languages with their associated images.
     *
     * @return array List of languages with ID, title, and image.
     */
    public function getLanguagesWithImages()
    {
        $languages = [];
        foreach ($this->languages as $langTag => $row) {
            $languages[$langTag] = [
                'id' => (int) $row['lang_id'],
                'title' => (string) $row['title'],
                'image' => (string) $row['file']
            ];
        }

        return $languages;
    }
}
