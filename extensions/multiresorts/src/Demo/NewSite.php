<?php

namespace DevCarl\Extensions\Multiresorts\Demo;

use PDO;

/**
 * Whether the extension is installed on a new site or on a site that has its
 * own content. The demo dresses only a new site: one whose home page still
 * holds the sample text of DevCarl CMS, or already the text of the demo, in
 * every language. A site whose home page was written by its owner keeps
 * everything as it is: no catalogue, brand or contact details of the demo,
 * and no sample rewritten (decision of the user, 2 October 2026, for the
 * extension sold alone as an add-on of DevCarl CMS). The import of a legacy
 * site, which replaces the content, only goes into a new site either.
 */
final class NewSite
{
    /** @var bool|null Decision taken in this request, for the steps of the installation that have no database. */
    private static $decided = null;

    /**
     * Whether this site is new, read from its home page; the decision is
     * kept for the rest of the request (decided()).
     */
    public static function check(PDO $db): bool
    {
        $content = require dirname(__DIR__, 2) . '/demo/site.php';
        $statement = $db->query('SELECT id, lang, text FROM pm_page WHERE home = 1');
        $rows = $statement !== false ? $statement->fetchAll(PDO::FETCH_ASSOC) : [];
        self::$decided = self::fromHome($rows, $content['home']);

        return self::$decided;
    }

    /**
     * The last decision of check() in this request, null when it was not
     * taken: the installation copies the brand of the demo, which has no
     * database, after the steps that take it (migrations 0064 to 0067).
     */
    public static function decided(): ?bool
    {
        return self::$decided;
    }

    /**
     * Each language of the home page holds the sample of DevCarl CMS or the
     * text of the demo: changed in one of them, the site is its owner's.
     *
     * @param array<int,array<string,mixed>> $rows Rows of the home page (id, lang, text), one per language.
     * @param array $home The home page of demo/site.php: the fragments of the samples of DevCarl CMS, the texts of the demo.
     */
    public static function fromHome(array $rows, array $home): bool
    {
        if ($rows === [] || count(array_unique(array_map('intval', array_column($rows, 'id')))) !== 1) {
            return false;
        }
        $demo = array_filter([$home['en']['text'] ?? '', $home['fr']['text'] ?? '']);
        foreach ($rows as $row) {
            if (!in_array((string) ($row['text'] ?? ''), $demo, true) && !DemoSite::untouched([$row], 'text', $home['sample'])) {
                return false;
            }
        }

        return true;
    }
}
