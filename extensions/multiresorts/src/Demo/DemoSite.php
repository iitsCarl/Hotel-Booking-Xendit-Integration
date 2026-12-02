<?php

namespace DevCarl\Extensions\Multiresorts\Demo;

use DevCarl\Extensions\Multiresorts\ConfigFile;
use PDO;
use RuntimeException;

/**
 * A hotel website in place of the samples of DevCarl CMS ("Best CMS Ever" and
 * lorem ipsum before 8.1.1, texts presenting the CMS since): slides of
 * hotels, blocks of the home page, text of the footer, travel articles in the
 * blog, and the sample page out of the menu. A sample is known by a fragment
 * of its text in one of these versions.
 * Only a new site is dressed (NewSite: its home page is still the sample),
 * and only the samples it left as installed are replaced: installing the
 * extension on a live site keeps all its content. Content comes from
 * demo/site.php.
 */
final class DemoSite
{
    /** Legends of the sample slides of DevCarl CMS, before 8.1.1 and since, in English and French. */
    private const SAMPLE_SLIDES = [
        'Best CMS Ever',
        'Your website, your way<br><small>DevCarl CMS', 'Votre site, à votre façon<br><small>DevCarl CMS',
        'In every language<br><small>Right to left included', 'Dans toutes les langues<br><small>De droite à gauche comprises'
    ];
    /** Texts of the sample articles of DevCarl CMS, before 8.1.1 and since, in English and French. */
    private const SAMPLE_ARTICLES = [
        'Nullam molestie, nunc eu consequat varius',
        'Every piece of content is edited in the same kind of form', 'Chaque contenu se modifie dans le même genre de formulaire',
        'An extension is a folder of its own', 'Une extension est un dossier à part',
        'Add a language in the administration', 'Ajoutez une langue dans l’administration',
        'Set your logo, favicon, e-mail banner', 'Choisissez votre logo, votre icône'
    ];

    /** @var PDO */
    private $db;
    /** @var DemoMedia */
    private $media;
    /** @var array See demo/site.php. */
    private $content;
    /** @var array<int,string> Language id => "fr" or "en". */
    private $languages = [];

    public function __construct(PDO $db, DemoMedia $media, array $content)
    {
        $this->db = $db;
        $this->media = $media;
        $this->content = $content;
        foreach ($db->query('SELECT id, tag FROM pm_lang ORDER BY main DESC, `rank`, id')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $this->languages[(int) $row['id']] = strtolower(substr((string) $row['tag'], 0, 2)) === 'fr' ? 'fr' : 'en';
        }
    }

    /**
     * @return string[] What was replaced, for the log of the installation.
     */
    public function install(): array
    {
        // A site whose home page is its own keeps all its content, the samples it left as they were included.
        if ($this->languages === [] || !NewSite::check($this->db)) {
            return [];
        }

        return array_values(array_filter([
            $this->homePage() ? 'home page' : null,
            $this->slides() ? 'slides' : null,
            $this->widgets() > 0 ? 'widgets' : null,
            $this->articles() > 0 ? 'articles' : null,
            $this->samplePage() ? 'sample page' : null
        ]));
    }

    /**
     * Name, address and phone numbers of the demo company in config/config.php,
     * and the colors of the theme of the edition (Panda Resort has its blues;
     * Multi Resorts none, it keeps those of the theme), when the site is the
     * demo and has none of them: a site with one of its own contact details,
     * or one of its own colors, keeps them all, the two never mix.
     *
     * @return string[] The constants written.
     */
    public function contact(string $siteRoot): array
    {
        $file = rtrim($siteRoot, '/\\') . '/config/config.php';
        $config = is_file($file) ? file_get_contents($file) : false;
        if ($config === false || !$this->isDemoHome()) {
            return [];
        }
        $values = [];
        foreach (['contact', 'colors'] as $group) {
            $demo = is_array($this->content[$group] ?? null) ? $this->content[$group] : [];
            $current = [];
            foreach (array_keys($demo) as $name) {
                $current[$name] = ConfigFile::value($config, $name);
            }
            $values += $demo !== [] ? self::missingContact($current, $demo) : [];
        }
        if ($values === []) {
            return [];
        }
        $config = ConfigFile::replace($config, $values, $count);
        if ($count !== count($values)) {
            return [];
        }
        try {
            ConfigFile::write($file, $config);
        } catch (RuntimeException $exception) {
            // A config file the site cannot write keeps its values: the administration sets them in its settings.
            return [];
        }

        return array_keys($values);
    }

    /**
     * The contact details of the demo, when the site has none of them.
     *
     * @param array<string,string|null> $current Constant => value in the config file, null when it is not defined.
     * @param array<string,string> $demo
     * @return array<string,string>
     */
    public static function missingContact(array $current, array $demo): array
    {
        foreach (array_keys($demo) as $name) {
            if (!array_key_exists($name, $current) || $current[$name] === null || trim($current[$name]) !== '') {
                return [];
            }
        }

        return $demo;
    }

    /**
     * Whether the home page holds the text of the demo in one of its
     * languages: the site is the demo, not a site of its own.
     *
     * @param array<int,array<string,mixed>> $rows Rows of the home page, with their text.
     */
    public static function demoHome(array $rows, array $home): bool
    {
        $texts = array_filter([$home['en']['text'] ?? '', $home['fr']['text'] ?? '']);
        foreach ($rows as $row) {
            if (in_array((string) ($row['text'] ?? ''), $texts, true)) {
                return true;
            }
        }

        return false;
    }

    private function isDemoHome(): bool
    {
        return isset($this->content['home'])
            && self::demoHome($this->rows('SELECT text FROM pm_page WHERE home = 1'), $this->content['home']);
    }

    /**
     * Title, text and description of the home page, when they are the sample.
     */
    private function homePage(): bool
    {
        if (!isset($this->content['home'])) {
            return false;
        }
        $home = $this->content['home'];
        $rows = $this->rows('SELECT id, lang, text FROM pm_page WHERE home = 1');
        if (count(array_unique(array_column($rows, 'id'))) !== 1 || !self::untouched($rows, 'text', $home['sample'])) {
            return false;
        }
        $update = $this->db->prepare(
            'UPDATE pm_page SET subtitle = :subtitle, title = :title, title_tag = :title_tag, descr = :descr, text = :text, edit_date = :edited'
            . ' WHERE id = :id AND lang = :lang'
        );
        foreach ($rows as $row) {
            $text = $home[$this->languages[(int) $row['lang']] ?? 'en'] ?? $home['en'];
            $update->execute([
                ':subtitle' => $text['subtitle'],
                ':title' => $text['title'],
                ':title_tag' => $text['title_tag'],
                ':descr' => $text['descr'],
                ':text' => $text['text'],
                ':edited' => time(),
                ':id' => (int) $row['id'],
                ':lang' => (int) $row['lang']
            ]);
        }

        return true;
    }

    /**
     * The slides of the home page, when they are all the samples.
     */
    private function slides(): bool
    {
        $home = (int) $this->scalar("SELECT id FROM pm_page WHERE home = 1 OR page_model = 'home' ORDER BY home DESC, id LIMIT 1");
        $rows = $this->rows('SELECT id, lang, legend FROM pm_slide WHERE id_page = :page ORDER BY `rank`, id', [':page' => $home]);
        if ($home === 0 || !self::untouched($rows, 'legend', self::SAMPLE_SLIDES)) {
            return false;
        }

        $ids = array_values(array_unique(array_map('intval', array_column($rows, 'id'))));
        $update = $this->db->prepare('UPDATE pm_slide SET legend = :legend, url = :url, checked = 1, `rank` = :rank WHERE id = :id AND lang = :lang');
        $insert = $this->db->prepare('INSERT INTO pm_slide (id, lang, legend, url, id_page, checked, `rank`) VALUES (:id, :lang, :legend, :url, :page, 1, :rank)');
        foreach (array_values($this->content['slides']) as $index => $slide) {
            $id = $ids[$index] ?? (int) $this->scalar('SELECT COALESCE(MAX(id), 0) + 1 FROM pm_slide');
            foreach ($this->languages as $lang => $tag) {
                $params = [':id' => $id, ':lang' => $lang, ':legend' => $slide[$tag] ?? $slide['en'], ':url' => '', ':rank' => $index + 1];
                if (isset($ids[$index])) {
                    $update->execute($params);
                } else {
                    $insert->execute($params + [':page' => $home]);
                }
            }
            $this->media->detach('slide', $id);
            $this->media->attach('slide', $id, [$slide['photo']], array_keys($this->languages));
        }
        // Samples beyond the demo slides are unpublished.
        foreach (array_slice($ids, count($this->content['slides'])) as $id) {
            $this->db->prepare('UPDATE pm_slide SET checked = 0 WHERE id = :id')->execute([':id' => $id]);
        }

        return true;
    }

    /**
     * The widgets whose content is still the sample of DevCarl CMS.
     */
    private function widgets(): int
    {
        $count = 0;
        $update = $this->db->prepare('UPDATE pm_widget SET title = :title, subtitle = :subtitle, content = :content WHERE id = :id AND lang = :lang');
        foreach ($this->content['widgets'] as $widget) {
            foreach ($this->samples($widget['type'], $widget['sample']) as $id) {
                $current = $this->rows('SELECT lang, title, subtitle FROM pm_widget WHERE id = :id', [':id' => $id]);
                foreach ($current as $row) {
                    $tag = $this->languages[(int) $row['lang']] ?? 'en';
                    $text = $widget[$tag] ?? $widget['en'];
                    $update->execute([
                        ':id' => $id,
                        ':lang' => (int) $row['lang'],
                        ':title' => $text['title'] ?? $row['title'],
                        ':subtitle' => $text['subtitle'] ?? $row['subtitle'],
                        ':content' => $text['content']
                    ]);
                }
                if (isset($widget['photo']) && $this->media->has($widget['photo'])) {
                    $this->media->detach('widget', $id);
                    $this->media->attach('widget', $id, [$widget['photo']], array_column($current, 'lang'));
                }
                $count++;
            }
        }
        foreach ($this->content['hidden'] as $widget) {
            foreach ($this->samples($widget['type'], $widget['sample']) as $id) {
                $this->db->prepare('UPDATE pm_widget SET checked = 0 WHERE id = :id')->execute([':id' => $id]);
                $count++;
            }
        }

        return $count;
    }

    /**
     * The sample articles, rewritten as travel articles of the blog.
     */
    private function articles(): int
    {
        $blog = (int) $this->scalar("SELECT id FROM pm_page WHERE page_model = 'blog' ORDER BY checked DESC, id LIMIT 1");
        $aliases = $this->content['sample_articles'];
        $params = [];
        foreach ($aliases as $index => $alias) {
            $params[':alias' . $index] = $alias;
        }
        // An article whose text was changed in a language is the site's own.
        $ids = self::untouchedIds($this->rows(
            'SELECT id, text FROM pm_article WHERE alias IN (' . implode(', ', array_keys($params)) . ') ORDER BY `rank`, id',
            $params
        ), 'text', self::SAMPLE_ARTICLES);

        $update = $this->db->prepare(
            'UPDATE pm_article SET title = :title, subtitle = :subtitle, alias = :alias, short_text = :short, text = :text,'
            . ' id_page = :page, home = 1, checked = 1, `rank` = :rank, edit_date = :edited WHERE id = :id AND lang = :lang'
        );
        $count = 0;
        foreach (array_values($this->content['articles']) as $index => $article) {
            if (!isset($ids[$index])) {
                break;
            }
            $id = $ids[$index];
            $languages = [];
            foreach ($this->rows('SELECT lang, id_page FROM pm_article WHERE id = :id', [':id' => $id]) as $row) {
                $text = $article[$this->languages[(int) $row['lang']] ?? 'en'] ?? $article['en'];
                $update->execute([
                    ':id' => $id,
                    ':lang' => (int) $row['lang'],
                    ':title' => $text['title'],
                    ':subtitle' => $text['subtitle'],
                    ':alias' => $text['alias'],
                    ':short' => $text['short_text'],
                    ':text' => $text['text'],
                    ':page' => $blog > 0 ? $blog : (int) $row['id_page'],
                    ':rank' => $index + 1,
                    ':edited' => time()
                ]);
                $languages[] = (int) $row['lang'];
            }
            $this->media->detach('article', $id);
            $this->media->attach('article', $id, [$article['photo']], $languages);
            $count++;
        }
        // Samples beyond the demo articles are unpublished.
        foreach (array_slice($ids, count($this->content['articles'])) as $id) {
            $this->db->prepare('UPDATE pm_article SET checked = 0 WHERE id = :id')->execute([':id' => $id]);
        }

        return $count;
    }

    /**
     * The sample page out of the site; its entry of the main menu leads to the blog.
     */
    private function samplePage(): bool
    {
        $sample = $this->content['sample_page'];
        $params = [':model' => $sample['model']];
        $aliases = [];
        foreach ($sample['aliases'] as $index => $alias) {
            $params[':alias' . $index] = $alias;
            $aliases[] = ':alias' . $index;
        }
        $texts = [];
        foreach ($sample['texts'] as $index => $text) {
            $params[':text' . $index] = '%' . $text . '%';
            $texts[] = 'text LIKE :text' . $index;
        }
        $page = (int) $this->scalar(
            'SELECT id FROM pm_page WHERE page_model = :model AND checked = 1 AND alias IN (' . implode(', ', $aliases) . ')'
            . ' AND (' . implode(' OR ', $texts) . ') LIMIT 1',
            $params
        );
        if ($page === 0 || (int) $this->scalar('SELECT COUNT(*) FROM pm_article WHERE id_page = :page AND checked = 1', [':page' => $page]) > 0) {
            return false;
        }
        $this->db->prepare('UPDATE pm_page SET checked = 0 WHERE id = :id')->execute([':id' => $page]);

        $blog = $this->rows("SELECT id, lang, name FROM pm_page WHERE page_model = 'blog' AND checked = 1 ORDER BY id", []);
        $names = [];
        foreach ($blog as $row) {
            $names[(int) $row['lang']] = (string) $row['name'];
        }
        $blogId = $blog !== [] ? (int) $blog[0]['id'] : 0;
        $menus = $this->rows("SELECT id, lang FROM pm_menu WHERE item_type = 'page' AND id_item = :page", [':page' => $page]);
        foreach ($menus as $menu) {
            if ($blogId > 0 && (int) $this->scalar(
                "SELECT COUNT(*) FROM pm_menu WHERE item_type = 'page' AND id_item = :blog AND main = 1 AND lang = :lang",
                [':blog' => $blogId, ':lang' => (int) $menu['lang']]
            ) === 0) {
                $this->db->prepare('UPDATE pm_menu SET id_item = :blog, name = :name, title = :title WHERE id = :id AND lang = :lang')->execute([
                    ':blog' => $blogId,
                    ':name' => $names[(int) $menu['lang']] ?? 'Blog',
                    ':title' => $names[(int) $menu['lang']] ?? 'Blog',
                    ':id' => (int) $menu['id'],
                    ':lang' => (int) $menu['lang']
                ]);
            } else {
                $this->db->prepare('UPDATE pm_menu SET checked = 0 WHERE id = :id AND lang = :lang')->execute([':id' => (int) $menu['id'], ':lang' => (int) $menu['lang']]);
            }
        }

        return true;
    }

    /**
     * Ids of the widgets of a type whose content still holds a fragment of their sample.
     *
     * @param string|string[] $fragments
     * @return int[]
     */
    private function samples(string $type, string|array $fragments): array
    {
        return self::untouchedIds($this->rows(
            'SELECT id, content FROM pm_widget WHERE COALESCE(type, \'\') = :type AND checked = 1 ORDER BY `rank`, id',
            [':type' => $type]
        ), 'content', $fragments);
    }

    /**
     * Whether rows still hold the sample they were installed with, in every
     * language: changed in one of them, the content is the site's own. Each
     * row holds one of the fragments (a sample in one language, or of one
     * version of DevCarl CMS).
     *
     * @param array<int,array<string,mixed>> $rows
     * @param string|string[] $fragments
     */
    public static function untouched(array $rows, string $field, string|array $fragments): bool
    {
        if ($rows === []) {
            return false;
        }
        foreach ($rows as $row) {
            $text = (string) ($row[$field] ?? '');
            $found = false;
            foreach ((array) $fragments as $fragment) {
                if ($fragment !== '' && strpos($text, $fragment) !== false) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                return false;
            }
        }

        return true;
    }

    /**
     * Ids of the items whose rows are all untouched, in the order of the rows.
     *
     * @param array<int,array<string,mixed>> $rows Rows with an id, one per item and language.
     * @param string|string[] $fragments
     * @return int[]
     */
    public static function untouchedIds(array $rows, string $field, string|array $fragments): array
    {
        $items = [];
        foreach ($rows as $row) {
            $items[(int) $row['id']][] = $row;
        }

        return array_values(array_filter(array_keys($items), static function (int $id) use ($items, $field, $fragments) {
            return self::untouched($items[$id], $field, $fragments);
        }));
    }

    private function rows(string $sql, array $params = []): array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function scalar(string $sql, array $params = [])
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);

        return $statement->fetchColumn();
    }
}
