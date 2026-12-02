<?php

namespace DevCarl\Common\Services\Import;

use DevCarl\Admin\Models\SettingsModel;
use DevCarl\Common\Services\OptionStore;
use DevCarl\Common\Utils\UrlUtils;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Import of a DevCarl CMS 7 site into this site, installed beside it, step by
 * step: the content (languages, pages, articles, menus, widgets, slides,
 * media library, comments, messages, texts, e-mails), the accounts, the
 * files of the media, the logos, then the settings. The old site is only
 * read.
 *
 * The schema of version 7 is a part of that of version 8: its rows are taken
 * with their ids, so that the media folders (medias/{module}/{size}/{id}/),
 * the menus and the addresses stay the same. They replace the content of
 * this site, the sample content of a new site; what version 8 needs and the
 * old site lacks is kept, in the languages of the old site: the new texts
 * and e-mails, the privacy policy page and its menu entry, the slideshow
 * widget of the home page. The accounts of this site are kept; an account of
 * the old site with the same login or e-mail is the same person.
 *
 * Each call does one step, or a slice of a long one (accounts whose old
 * passwords must be wrapped, files), and the state of the import is kept in
 * the options of the site: a closed page resumes it. The content step runs
 * in one transaction: it fails without writing anything.
 */
final class Version7Importer
{
    public const SCOPE = 'import_v7';
    public const STEPS = ['content', 'users', 'files', 'settings', 'finish'];
    /** Seconds of work of a call of a long step, under the time limit of a shared host. */
    private const SLICE = 8;
    private const LOCK = 'devcarl_import_v7';

    /** Tables of content the import replaces, in the order of their writing. */
    private const CONTENT_TABLES = [
        'pm_lang', 'pm_lang_file', 'pm_currency', 'pm_location', 'pm_social',
        'pm_page', 'pm_page_file', 'pm_tag', 'pm_article', 'pm_article_file', 'pm_menu',
        'pm_widget', 'pm_widget_file', 'pm_slide', 'pm_slide_file', 'pm_media', 'pm_media_file',
        'pm_comment', 'pm_message', 'pm_popup', 'pm_text', 'pm_email_content'
    ];
    /** Tables of this site that point to its former content (and its forms, which version 7 did not have), emptied with it. */
    private const CLEARED_TABLES = ['pm_activity', 'pm_autosave', 'pm_edit_lock', 'pm_trash', 'pm_url_history', 'pm_media_folder', 'pm_form_submission', 'pm_form_field', 'pm_form'];
    /** Tables of version 7 that this site keeps as its own. */
    private const KEPT_TABLES = ['pm_user', 'pm_country'];
    /** Folders of the media that are never copied: uploads waiting for their form. */
    private const SKIPPED_FOLDERS = ['tmp'];
    /** Logos of the theme of version 7, by file name, with the fingerprint of the sample shipped with it. */
    private const LOGOS = [
        'logo.png' => '5eea163cbdeb7be074aeacab089969ac',
        'footer-logo.png' => 'd52b8cc1f2c70f211eb2091eefe9bac7',
        'favicon.png' => 'c0970a7801a1c9d8b8f6ff087631656a',
        'header-mail.png' => '0ae46a90520b653ff4fba90b9d6be1c0'
    ];

    /** @var PDO */
    private $db;
    /** @var OptionStore */
    private $options;
    /** @var string Root of this site, with a trailing slash. */
    private $root;
    /** @var callable(): float */
    private $clock;

    public function __construct(PDO $db, string $root, ?callable $clock = null)
    {
        $this->db = $db;
        $this->options = new OptionStore($db);
        $this->root = rtrim(str_replace('\\', '/', $root), '/') . '/';
        $this->clock = $clock ?? static function (): float {
            return microtime(true);
        };
    }

    /**
     * What the import would take from the site at a path, without writing anything.
     *
     * @throws RuntimeException With the reason of Version7Source::open().
     * @return array<string,mixed>
     */
    public function analyse(string $path): array
    {
        $source = Version7Source::open($path, $this->root);
        $settings = $source->settings();
        $languages = [];
        foreach ($source->rows('pm_lang') as $row) {
            $languages[] = trim((string) ($row['title'] ?? $row['tag'] ?? ''));
        }
        $counts = [];
        foreach (['pm_page' => 'pages', 'pm_article' => 'articles', 'pm_menu' => 'menus', 'pm_widget' => 'widgets', 'pm_slide' => 'slides',
                  'pm_media' => 'media', 'pm_comment' => 'comments', 'pm_message' => 'messages', 'pm_user' => 'users'] as $table => $name) {
            $counts[$name] = $this->distinctItems($source, $table);
        }
        $media = $source->mediaRoot();

        return [
            'path' => $source->root(),
            'title' => (string) ($settings['SITE_TITLE'] ?? ''),
            'languages' => array_values(array_filter($languages)),
            'counts' => $counts,
            'files' => $media !== null ? count($this->mediaFiles($media)) : 0,
            'unknown_tables' => $this->unknownTables($source),
            'replaced' => [
                'pages' => $this->countSite('pm_page'),
                'articles' => $this->countSite('pm_article'),
                'widgets' => $this->countSite('pm_widget'),
                'forms' => $this->countSite('pm_form')
            ]
        ];
    }

    /**
     * Starts an import from the site at a path: the steps run with next().
     *
     * @throws RuntimeException With the reason of Version7Source::open().
     */
    public function start(string $path): void
    {
        $source = Version7Source::open($path, $this->root);
        $this->save([
            'path' => $source->root(),
            'step' => 0,
            'cursor' => 0,
            'counts' => [],
            'notes' => [],
            'users' => [],
            'started' => time()
        ]);
        $this->options->delete(self::SCOPE, 'report');
    }

    /**
     * The import under way, or null.
     *
     * @return array<string,mixed>|null
     */
    public function state(): ?array
    {
        $state = $this->options->get(self::SCOPE, 'state');

        return is_array($state) ? $state : null;
    }

    /**
     * The report of the last import, or null.
     *
     * @return array<string,mixed>|null
     */
    public function report(): ?array
    {
        $report = $this->options->get(self::SCOPE, 'report');

        return is_array($report) ? $report : null;
    }

    public function cancel(): void
    {
        $this->options->delete(self::SCOPE, 'state');
    }

    /**
     * Runs the current step, or a slice of it.
     *
     * @return array{step:string,done:bool,finished:bool,progress:string}
     * @throws RuntimeException busy, no_import, or the reason of a failed step.
     */
    public function next(): array
    {
        $state = $this->state();
        if ($state === null) {
            throw new RuntimeException('no_import');
        }
        if ((int) $this->db->query("SELECT GET_LOCK('" . self::LOCK . "', 0)")->fetchColumn() !== 1) {
            throw new RuntimeException('busy');
        }
        try {
            $step = self::STEPS[(int) $state['step']] ?? 'finish';
            $source = Version7Source::open((string) $state['path'], $this->root);
            // Where a long step stands (done/total), told by the step.
            $state['progress'] = '';
            $done = $this->{'step' . ucfirst($step)}($source, $state);
            if ($done) {
                $state['step'] = (int) $state['step'] + 1;
                $state['cursor'] = 0;
            }
            $finished = $state['step'] >= count(self::STEPS);
            if ($finished) {
                $this->options->delete(self::SCOPE, 'state');
            } else {
                $this->save($state);
            }

            return ['step' => $step, 'done' => $done, 'finished' => $finished, 'progress' => (string) ($state['progress'] ?? '')];
        } finally {
            $this->db->query("SELECT RELEASE_LOCK('" . self::LOCK . "')");
        }
    }

    /**
     * Runs every step to the end (command line).
     *
     * @param callable(array):void|null $progress Called after each call of a step.
     */
    public function run(?callable $progress = null): void
    {
        do {
            $result = $this->next();
            if ($progress !== null) {
                $progress($result);
            }
        } while (!$result['finished']);
    }

    // ------------------------------------------------------------ steps

    /**
     * Languages and content, in one transaction: the content of this site is replaced by that of the old site,
     * with what version 8 needs and the old site lacks.
     */
    private function stepContent(Version7Source $source, array &$state): bool
    {
        $siteLanguages = $this->siteRows('pm_lang');
        $siteTags = [];
        $siteMain = 0;
        foreach ($siteLanguages as $row) {
            $siteTags[(int) $row['id']] = (string) $row['tag'];
            if ((int) ($row['main'] ?? 0) === 1) {
                $siteMain = (int) $row['id'];
            }
        }
        $siteMain = $siteMain ?: (int) array_key_first($siteTags);
        $oldTags = [];
        foreach ($source->rows('pm_lang') as $row) {
            $oldTags[(int) $row['id']] = (string) $row['tag'];
        }
        if ($oldTags === []) {
            throw new RuntimeException('no_language');
        }
        $base = Version7Rules::baseLanguages($oldTags, $siteTags, $siteMain);

        // What this site keeps for the old one: its texts and e-mails, its privacy page and its slideshow widget.
        $siteTexts = $this->siteRows('pm_text');
        $siteEmails = $this->siteRows('pm_email_content');
        $privacyPages = $this->siteRowsWhere('pm_page', "page_model = 'privacy'");
        $privacyIds = array_values(array_unique(array_map('intval', array_column($privacyPages, 'id'))));
        $privacyMenus = $privacyIds !== [] ? $this->siteRowsWhere('pm_menu', "item_type = 'page' AND id_item IN (" . implode(',', $privacyIds) . ')') : [];
        $slideshows = $this->siteRowsWhere('pm_widget', "type = 'slideshow'");

        $icons = [];
        $this->db->beginTransaction();
        $this->db->exec('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach (array_merge(array_reverse(self::CONTENT_TABLES), self::CLEARED_TABLES) as $table) {
                if ($this->siteHasTable($table)) {
                    $this->db->exec('DELETE FROM `' . $table . '`');
                }
            }
            foreach (self::CONTENT_TABLES as $table) {
                if (in_array($table, ['pm_text', 'pm_email_content'], true)) {
                    continue;
                }
                $rows = $source->rows($table);
                foreach ($rows as $row) {
                    foreach ($row as $value) {
                        foreach (is_string($value) ? Version7Rules::iconNames($value) : [] as $name) {
                            $icons[$name] = true;
                        }
                    }
                }
                if ($table === 'pm_page') {
                    foreach ($rows as &$row) {
                        $row['text'] = Version7Rules::pageText((string) ($row['text'] ?? ''), (string) ($row['page_model'] ?? ''));
                    }
                    unset($row);
                }
                $this->insert($table, $rows, $source->columns($table));
            }

            $oldTexts = $source->rows('pm_text');
            $this->insert('pm_text', Version7Rules::texts($siteTexts, $oldTexts, $base, $oldTags, ['value'], Version7Rules::CHANGED_TEXTS), ['id', 'lang', 'name', 'value']);
            $oldEmails = $source->rows('pm_email_content');
            $this->insert('pm_email_content', Version7Rules::texts($siteEmails, $oldEmails, $base, $oldTags, ['subject', 'content']), ['id', 'lang', 'name', 'subject', 'content']);

            $pages = $source->rows('pm_page');
            if ($privacyPages !== [] && !in_array('privacy', array_column($pages, 'page_model'), true)) {
                $this->addPrivacyPage($privacyPages, $privacyMenus, $pages, $source->rows('pm_menu'), $base);
                $state['notes'][] = ['info', 'privacy_page'];
            }
            $widgets = $source->rows('pm_widget');
            $slidePages = array_values(array_unique(array_map('intval', array_column($source->rows('pm_slide'), 'id_page'))));
            if ($slideshows !== [] && $slidePages !== [] && !in_array('slideshow', array_column($widgets, 'type'), true)) {
                $this->addSlideshow($slideshows, $widgets, $slidePages, $base);
            }
            $this->db->exec('SET FOREIGN_KEY_CHECKS = 1');
            $this->db->commit();
        } catch (Throwable $exception) {
            $this->db->rollBack();
            $this->db->exec('SET FOREIGN_KEY_CHECKS = 1');
            error_log('Import of a DevCarl CMS 7 site, content: ' . $exception->getMessage());
            throw new RuntimeException('content_failed');
        }

        $state['counts'] = array_merge($state['counts'], [
            'languages' => count($oldTags),
            'pages' => $this->distinctItems($source, 'pm_page'),
            'articles' => $this->distinctItems($source, 'pm_article'),
            'menus' => $this->distinctItems($source, 'pm_menu'),
            'widgets' => $this->distinctItems($source, 'pm_widget'),
            'slides' => $this->distinctItems($source, 'pm_slide'),
            'media' => $this->distinctItems($source, 'pm_media'),
            'comments' => $this->distinctItems($source, 'pm_comment'),
            'messages' => $this->distinctItems($source, 'pm_message')
        ]);
        foreach ($this->unknownTables($source) as $table) {
            $state['notes'][] = ['todo', 'unknown_table', $table];
        }
        // Pages and widgets the theme of this site does not draw: a page would answer with a page not found, a
        // widget would show its text alone.
        $pages = $source->rows('pm_page');
        foreach ($this->undrawn('views', array_merge(array_column($pages, 'page_model'), array_column($pages, 'article_model'))) as $model) {
            $state['notes'][] = ['todo', 'unknown_page_model', $model];
        }
        foreach ($this->undrawn('widgets', array_column($widgets, 'type')) as $type) {
            $state['notes'][] = ['todo', 'unknown_widget_type', $type];
        }
        $css = UrlUtils::getFromTemplate('assets/icons/icons.css', false);
        $undrawnIcons = $css !== '' ? Version7Rules::undrawnIcons(array_keys($icons), (string) file_get_contents($css)) : [];
        if ($undrawnIcons !== []) {
            $state['notes'][] = ['todo', 'undrawn_icons', implode(', ', $undrawnIcons)];
        }
        $pending = 0;
        foreach ($source->rows('pm_comment') as $row) {
            $pending += (int) ($row['checked'] ?? 1) === 1 ? 0 : 1;
        }
        if ($pending > 0) {
            $state['notes'][] = ['info', 'comments_pending', (string) $pending];
        }

        return true;
    }

    /**
     * Accounts of the old site, by slices: the accounts of this site stay; one of the old site with the same
     * login or e-mail is the same person. The oldest passwords (MD5) are wrapped, which takes time.
     */
    private function stepUsers(Version7Source $source, array &$state): bool
    {
        $siteUsers = $this->siteRows('pm_user');
        $byKey = [];
        $ids = [];
        foreach ($siteUsers as $row) {
            $ids[(int) $row['id']] = true;
            foreach (['login', 'email'] as $column) {
                $key = strtolower(trim((string) ($row[$column] ?? '')));
                if ($key !== '') {
                    $byKey[$column . ':' . $key] = (int) $row['id'];
                }
            }
        }
        $columns = array_values(array_intersect($source->columns('pm_user'), $this->siteColumns('pm_user')));
        $compulsory = $this->compulsory('pm_user');
        $started = ($this->clock)();
        $done = true;
        $rows = $source->rows('pm_user');
        foreach ($rows as $row) {
            $oldId = (int) $row['id'];
            if ($oldId <= (int) $state['cursor']) {
                continue;
            }
            if (($this->clock)() - $started > self::SLICE) {
                $done = false;
                break;
            }
            $same = $byKey['login:' . strtolower(trim((string) ($row['login'] ?? '')))] ?? $byKey['email:' . strtolower(trim((string) ($row['email'] ?? '')))] ?? null;
            if ($same !== null) {
                $state['users'][(string) $oldId] = $same;
            } else {
                $row['pass'] = Version7Rules::password((string) ($row['pass'] ?? ''));
                $values = [];
                foreach ($columns as $column) {
                    if ($column === 'id' && isset($ids[$oldId])) {
                        continue;
                    }
                    $values[$column] = $row[$column] ?? ($compulsory[$column] ?? null);
                }
                $insert = $this->db->prepare('INSERT INTO pm_user (`' . implode('`, `', array_keys($values)) . '`) VALUES (' . implode(', ', array_fill(0, count($values), '?')) . ')');
                $insert->execute(array_values($values));
                $newId = isset($values['id']) ? $oldId : (int) $this->db->lastInsertId();
                $ids[$newId] = true;
                $state['users'][(string) $oldId] = $newId;
            }
            $state['cursor'] = $oldId;
        }
        // The accounts of the old site, new on this site or already there.
        $state['counts']['users'] = count($state['users']);
        $state['progress'] = count($state['users']) . '/' . count($rows);

        return $done;
    }

    /**
     * Files of the media of the old site, by slices, in the same folders: a file already there, of the same
     * size, is kept. Then the logos of its theme, when they are not the samples of version 7.
     */
    private function stepFiles(Version7Source $source, array &$state): bool
    {
        $from = $source->mediaRoot();
        if ($from === null) {
            $state['notes'][] = ['todo', 'no_media_folder'];
            return true;
        }
        $to = $this->root . 'public/medias/';
        $files = $this->mediaFiles($from);
        $started = ($this->clock)();
        $index = (int) $state['cursor'];
        $total = count($files);
        for (; $index < $total; $index++) {
            if (($this->clock)() - $started > self::SLICE) {
                $state['cursor'] = $index;
                $state['progress'] = $index . '/' . $total;
                return false;
            }
            $relative = $files[$index];
            $target = $to . $relative;
            if (is_file($target) && filesize($target) === filesize($from . $relative)) {
                continue;
            }
            if (!is_dir(dirname($target)) && !@mkdir(dirname($target), 0755, true) && !is_dir(dirname($target))) {
                throw new RuntimeException('files_failed');
            }
            if (!@copy($from . $relative, $target)) {
                throw new RuntimeException('files_failed');
            }
            @chmod($target, 0644);
        }
        $state['progress'] = $total . '/' . $total;
        // The files of the old site, copied or already there.
        $state['counts']['files'] = $total;
        $state['counts']['logos'] = $this->copyLogos($source);

        return true;
    }

    /**
     * Settings of the old site, written in the configuration of this site as the settings screen does.
     */
    private function stepSettings(Version7Source $source, array &$state): bool
    {
        preg_match_all("/define\(\s*['\"](PMS_[A-Z0-9_]+)['\"]/", (string) @file_get_contents($this->root . 'config/config.php'), $known);
        $languages = array_map(static function (string $file): string {
            return basename($file, '.ini');
        }, glob($this->root . (defined('PMS_ADMIN_FOLDER') ? PMS_ADMIN_FOLDER : 'admin') . '/includes/langs/*.ini') ?: []);
        $settings = Version7Rules::settings($source->settings(), $known[1], $languages);
        if ($settings !== [] && !(new SettingsModel($this->db))->updateConfigFile($settings)) {
            throw new RuntimeException('settings_failed');
        }
        $state['counts']['settings'] = count($settings);
        $state['progress'] = (string) count($settings);
        if (($source->settings()['MAINTENANCE_MODE'] ?? '0') === '1') {
            $state['notes'][] = ['info', 'maintenance_not_imported'];
        }

        return true;
    }

    /**
     * Owners of the articles taken to the accounts of this site, and the report.
     */
    private function stepFinish(Version7Source $source, array &$state): bool
    {
        if ($this->siteHasColumn('pm_article', 'users')) {
            $update = $this->db->prepare('UPDATE pm_article SET users = :users WHERE id = :id AND lang = :lang');
            foreach ($this->siteRows('pm_article') as $row) {
                $owners = array_filter(array_map('trim', explode(',', (string) ($row['users'] ?? ''))), 'strlen');
                if ($owners === []) {
                    continue;
                }
                $mapped = array_values(array_unique(array_map(static function (string $id) use ($state): string {
                    return (string) ($state['users'][$id] ?? $id);
                }, $owners)));
                $update->execute([':users' => implode(',', $mapped), ':id' => $row['id'], ':lang' => $row['lang']]);
            }
        }
        $state['notes'][] = ['todo', 'check_theme'];
        $state['notes'][] = ['todo', 'check_colours'];
        $this->options->set(self::SCOPE, 'report', [
            'path' => $state['path'],
            'started' => (int) $state['started'],
            'finished' => time(),
            'counts' => $state['counts'],
            'notes' => $state['notes']
        ]);

        return true;
    }

    // ------------------------------------------------------------ helpers

    /**
     * The privacy policy page of this site, in the languages of the old site, after its pages, with a free
     * address, and its menu entries.
     */
    private function addPrivacyPage(array $privacyPages, array $privacyMenus, array $oldPages, array $oldMenus, array $base): void
    {
        $pageId = (int) max(array_merge([0], array_map('intval', array_column($oldPages, 'id')))) + 1;
        $rank = (int) max(array_merge([0], array_map('intval', array_column($oldPages, 'rank')))) + 1;
        $siteId = (int) $privacyPages[0]['id'];
        $byLanguage = [];
        foreach ($privacyPages as $row) {
            if ((int) $row['id'] === $siteId) {
                $byLanguage[(int) $row['lang']] = $row;
            }
        }
        $rows = [];
        foreach ($base as $lang => $siteLang) {
            $row = $byLanguage[$siteLang] ?? reset($byLanguage);
            $taken = [];
            foreach ($oldPages as $page) {
                if ((int) $page['lang'] === $lang) {
                    $taken[] = (string) $page['alias'];
                }
            }
            $row['id'] = $pageId;
            $row['lang'] = $lang;
            $row['alias'] = Version7Rules::freeAlias((string) $row['alias'], $taken);
            $row['id_parent'] = null;
            $row['rank'] = $rank;
            $row['home'] = 0;
            $rows[] = $row;
        }
        $this->insert('pm_page', $rows, $this->siteColumns('pm_page'));

        $menusBySite = [];
        foreach ($privacyMenus as $menu) {
            $menusBySite[(int) $menu['id']][(int) $menu['lang']] = $menu;
        }
        $menuId = (int) max(array_merge([0], array_map('intval', array_column($oldMenus, 'id'))));
        $menuRank = (int) max(array_merge([0], array_map('intval', array_column($oldMenus, 'rank'))));
        $rows = [];
        foreach ($menusBySite as $byMenuLanguage) {
            $menuId++;
            $menuRank++;
            foreach ($base as $lang => $siteLang) {
                $menu = $byMenuLanguage[$siteLang] ?? reset($byMenuLanguage);
                $menu['id'] = $menuId;
                $menu['lang'] = $lang;
                $menu['id_item'] = $pageId;
                $menu['id_parent'] = null;
                $menu['rank'] = $menuRank;
                $rows[] = $menu;
            }
        }
        $this->insert('pm_menu', $rows, $this->siteColumns('pm_menu'));
    }

    /**
     * The slideshow widget of version 8, on the pages that have slides: version 7 drew them in its home page.
     */
    private function addSlideshow(array $slideshows, array $oldWidgets, array $pages, array $base): void
    {
        $widgetId = (int) max(array_merge([0], array_map('intval', array_column($oldWidgets, 'id')))) + 1;
        $siteId = (int) $slideshows[0]['id'];
        $byLanguage = [];
        foreach ($slideshows as $row) {
            if ((int) $row['id'] === $siteId) {
                $byLanguage[(int) $row['lang']] = $row;
            }
        }
        $rows = [];
        foreach ($base as $lang => $siteLang) {
            $row = $byLanguage[$siteLang] ?? reset($byLanguage);
            $row['id'] = $widgetId;
            $row['lang'] = $lang;
            $row['pos'] = 'hero';
            $row['allpages'] = 0;
            $row['pages'] = implode(',', $pages);
            $row['checked'] = 1;
            $rows[] = $row;
        }
        $this->insert('pm_widget', $rows, $this->siteColumns('pm_widget'));
    }

    /**
     * The logos of the theme of the old site that are not the samples of version 7, as the logos of this site.
     */
    private function copyLogos(Version7Source $source): int
    {
        $template = preg_replace('/[^a-z0-9_-]/i', '', (string) ($source->settings()['TEMPLATE'] ?? 'default')) ?: 'default';
        $folder = $source->root() . 'templates/' . $template . '/assets/images/';
        $copied = 0;
        foreach (self::LOGOS as $file => $sample) {
            $path = $folder . $file;
            if (!is_file($path) || md5_file($path) === $sample || filesize($path) > 1048576) {
                continue;
            }
            $image = @getimagesize($path);
            if ($image === false || $image[2] !== IMAGETYPE_PNG) {
                continue;
            }
            $target = $this->root . 'public/branding/' . $file;
            if (!is_dir(dirname($target)) && !@mkdir(dirname($target), 0755, true) && !is_dir(dirname($target))) {
                continue;
            }
            if (@copy($path, $target)) {
                @chmod($target, 0644);
                $copied++;
            }
        }

        return $copied;
    }

    /**
     * Files of a media folder, relative to it, sorted: those of its sub-folders, without the uploads waiting
     * for their form and the files of its root (its .htaccess).
     *
     * @return string[]
     */
    private function mediaFiles(string $from): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($from, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($from)));
            $parts = explode('/', $relative);
            if (count($parts) < 2 || array_intersect($parts, self::SKIPPED_FOLDERS) !== [] || $parts[count($parts) - 1][0] === '.') {
                continue;
            }
            $files[] = $relative;
        }
        sort($files);

        return $files;
    }

    /**
     * Page models or widget types of the old site that the theme of this site does not draw.
     *
     * @param string $folder views or widgets.
     * @param array<int,mixed> $names
     * @return string[]
     */
    private function undrawn(string $folder, array $names): array
    {
        $missing = [];
        foreach (array_unique(array_map('strval', $names)) as $name) {
            if ($name !== '' && preg_match('/^[a-z0-9_-]+$/i', $name) === 1 && UrlUtils::getFromTemplate($folder . '/' . $name . '.php', false) === '') {
                $missing[] = $name;
            }
        }
        sort($missing);

        return $missing;
    }

    /**
     * Tables of the old site that the import does not take: those of modules of its own.
     *
     * @return string[]
     */
    private function unknownTables(Version7Source $source): array
    {
        $known = array_merge(self::CONTENT_TABLES, self::KEPT_TABLES);

        return array_values(array_filter(array_keys($source->schema()), static function (string $table) use ($known): bool {
            return !in_array($table, $known, true);
        }));
    }

    /**
     * Items of a table of the old site, a multilingual item counting once.
     */
    private function distinctItems(Version7Source $source, string $table): int
    {
        if (!$source->hasTable($table)) {
            return 0;
        }

        return in_array('lang', $source->columns($table), true)
            ? (int) $source->db()->query('SELECT COUNT(DISTINCT id) FROM `' . $table . '`')->fetchColumn()
            : $source->count($table);
    }

    /**
     * Writes rows in a table of this site, with the columns both sites have.
     *
     * @param string[] $sourceColumns
     */
    private function insert(string $table, array $rows, array $sourceColumns): int
    {
        if ($rows === []) {
            return 0;
        }
        $columns = array_values(array_intersect($sourceColumns, $this->siteColumns($table)));
        $compulsory = $this->compulsory($table);
        $written = 0;
        foreach (array_chunk($rows, 100) as $chunk) {
            $placeholders = [];
            $values = [];
            foreach ($chunk as $row) {
                $placeholders[] = '(' . implode(', ', array_fill(0, count($columns), '?')) . ')';
                foreach ($columns as $column) {
                    $values[] = $row[$column] ?? ($compulsory[$column] ?? null);
                }
            }
            $statement = $this->db->prepare('INSERT INTO `' . $table . '` (`' . implode('`, `', $columns) . '`) VALUES ' . implode(', ', $placeholders));
            $statement->execute($values);
            $written += count($chunk);
        }

        return $written;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function siteRows(string $table): array
    {
        return $this->siteHasTable($table) ? $this->db->query('SELECT * FROM `' . $table . '`')->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function siteRowsWhere(string $table, string $where): array
    {
        return $this->siteHasTable($table) ? $this->db->query('SELECT * FROM `' . $table . '` WHERE ' . $where)->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    private function countSite(string $table): int
    {
        if (!$this->siteHasTable($table)) {
            return 0;
        }

        return in_array('lang', $this->siteColumns($table), true)
            ? (int) $this->db->query('SELECT COUNT(DISTINCT id) FROM `' . $table . '`')->fetchColumn()
            : (int) $this->db->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn();
    }

    private function siteHasTable(string $table): bool
    {
        return $this->siteColumns($table) !== [];
    }

    private function siteHasColumn(string $table, string $column): bool
    {
        return in_array($column, $this->siteColumns($table), true);
    }

    /**
     * @return string[]
     */
    private function siteColumns(string $table): array
    {
        static $columns = [];
        if (!preg_match('/^[a-z0-9_]+$/', $table)) {
            return [];
        }
        if (!isset($columns[$table])) {
            $statement = $this->db->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :name ORDER BY ORDINAL_POSITION');
            $statement->execute([':name' => $table]);
            $columns[$table] = $statement->fetchAll(PDO::FETCH_COLUMN);
        }

        return $columns[$table];
    }

    /**
     * Columns of a table of this site that refuse an empty value and have no default, with the value an empty
     * one takes: a column version 8 made compulsory, left empty by the old site, would refuse the whole content.
     *
     * @return array<string,int|string>
     */
    private function compulsory(string $table): array
    {
        static $compulsory = [];
        if (!isset($compulsory[$table])) {
            $statement = $this->db->prepare("SELECT COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :name AND IS_NULLABLE = 'NO' AND COLUMN_DEFAULT IS NULL AND EXTRA NOT LIKE '%auto_increment%'");
            $statement->execute([':name' => $table]);
            $compulsory[$table] = [];
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $column) {
                $numeric = in_array(strtolower((string) $column['DATA_TYPE']), ['tinyint', 'smallint', 'mediumint', 'int', 'bigint', 'decimal', 'float', 'double'], true);
                $compulsory[$table][(string) $column['COLUMN_NAME']] = $numeric ? 0 : '';
            }
        }

        return $compulsory[$table];
    }

    private function save(array $state): void
    {
        if (!$this->options->set(self::SCOPE, 'state', $state)) {
            throw new RuntimeException('state_not_saved');
        }
    }
}
