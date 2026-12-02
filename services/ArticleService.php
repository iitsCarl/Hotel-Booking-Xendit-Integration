<?php

namespace DevCarl\Services;

use DevCarl\Models\Article;
use DevCarl\Common\Utils\DbUtils;
use PDO;

class ArticleService
{
    protected $pms_db;
    protected $allArticles = [];
    protected $siteContext;
    private $articlesByPageAndAlias = [];

    public function __construct($db, $siteContext)
    {
        $this->pms_db = $db;
        $this->siteContext = $siteContext;
    }

    /**
     * Load articles and their list metadata with bounded batch queries.
     */
    public function getAllArticles(array $pageIds, array $allPages)
    {
        $pageIds = array_values(array_filter(array_unique(array_map('intval', $pageIds)), function ($id) {
            return $id > 0;
        }));
        if (!$pageIds) {
            $this->allArticles = [];
            return [];
        }

        [$in, $params] = $this->buildIdList($pageIds, 'article_page');
        $params[':lang'] = (int) PMS_LANG_ID;
        $now = time();
        $params[':publish_now'] = $now;
        $params[':unpublish_now'] = $now;
        $langPattern = '(^|,)' . (int) PMS_LANG_ID . '(,|$)';
        $params[':show_lang'] = $langPattern;
        $params[':hide_lang'] = $langPattern;
        $trashExclusion = DbUtils::dbTrashExclusion($this->pms_db, 'article', 'pm_article');

        $stmt = $this->pms_db->prepare(
            "SELECT * FROM pm_article
             WHERE id_page IN ($in)
               AND checked = 1
               AND (publish_date IS NULL OR publish_date <= :publish_now)
               AND (unpublish_date IS NULL OR unpublish_date > :unpublish_now)
               AND lang = :lang
               AND (show_langs IS NULL OR show_langs = '' OR show_langs REGEXP :show_lang)
               AND (hide_langs IS NULL OR hide_langs = '' OR hide_langs NOT REGEXP :hide_lang)"
             . ($trashExclusion !== '' ? ' AND ' . $trashExclusion : '') . "
             ORDER BY COALESCE(publish_date, add_date) DESC, id DESC"
        );
        if (!$stmt->execute($params)) {
            $this->allArticles = [];
            return [];
        }

        $articles = [];
        $this->articlesByPageAndAlias = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $pageId = (int) $row['id_page'];
            if (!isset($allPages[$pageId])) {
                continue;
            }

            // Rich text stays raw in the catalogue; Controller::render()
            // sanitizes only the page or article actually displayed.
            $article = new Article($this->pms_db, $this->siteContext);
            $article->populateProperties($row);
            $article->images = [];
            $article->videos = [];
            $article->itemComments = [];
            $article->num_comments = 0;
            $article->tags_values = [];
            $article->path = $this->buildPath($article, $allPages[$pageId]);

            $id = (int) $article->id;
            $articles[$id] = $article;
            $this->articlesByPageAndAlias[$pageId][(string) $article->alias] = $article;
        }

        if ($articles) {
            $this->attachFiles($articles);
            $this->attachCommentCounts($articles);
            $this->attachTags($articles);
            $this->attachAuthors($articles);
        }

        $this->allArticles = $articles;
        return $articles;
    }

    public function getArticle($id)
    {
        return is_numeric($id) ? ($this->allArticles[(int) $id] ?? null) : null;
    }

    /**
     * Published translations of an article with the alias of their parent
     * page in the same language, keyed by language id. Articles pointing to
     * an external URL have no local translation.
     *
     * @return array<int, array{alias: string, page_alias: string}>
     */
    public function getTranslations($articleId)
    {
        $articleId = (int) $articleId;
        if ($articleId <= 0) {
            return [];
        }

        $visibleIn = static function ($alias) {
            return "({$alias}.show_langs IS NULL OR {$alias}.show_langs = '' OR CONCAT(',', {$alias}.show_langs, ',') LIKE CONCAT('%,', {$alias}.lang, ',%'))"
                . " AND ({$alias}.hide_langs IS NULL OR {$alias}.hide_langs = '' OR CONCAT(',', {$alias}.hide_langs, ',') NOT LIKE CONCAT('%,', {$alias}.lang, ',%'))";
        };
        $exclusions = array_filter([
            DbUtils::dbTrashExclusion($this->pms_db, 'article', 'a'),
            DbUtils::dbTrashExclusion($this->pms_db, 'page', 'p')
        ]);
        $now = time();
        $stmt = $this->pms_db->prepare(
            'SELECT a.lang, a.alias, p.alias AS page_alias
             FROM pm_article a
             INNER JOIN pm_page p ON p.id = a.id_page AND p.lang = a.lang AND p.checked = 1
             WHERE a.id = :id AND a.checked = 1
               AND (a.url IS NULL OR a.url = \'\')
               AND (a.publish_date IS NULL OR a.publish_date <= :published_before)
               AND (a.unpublish_date IS NULL OR a.unpublish_date > :unpublished_after)
               AND ' . $visibleIn('a') . ' AND ' . $visibleIn('p')
            . ($exclusions ? ' AND ' . implode(' AND ', $exclusions) : '')
        );
        if (!$stmt || !$stmt->execute([':id' => $articleId, ':published_before' => $now, ':unpublished_after' => $now])) {
            return [];
        }

        $translations = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $translations[(int) $row['lang']] = [
                'alias' => (string) $row['alias'],
                'page_alias' => (string) $row['page_alias']
            ];
        }

        return $translations;
    }

    public function getArticleByAlias($alias, $pageId = null)
    {
        if (!is_string($alias)) {
            return null;
        }

        if ($pageId !== null) {
            return $this->articlesByPageAndAlias[(int) $pageId][$alias] ?? null;
        }

        foreach ($this->articlesByPageAndAlias as $articlesByAlias) {
            if (isset($articlesByAlias[$alias])) {
                return $articlesByAlias[$alias];
            }
        }

        return null;
    }

    public function getArticlesByPageId($pageId)
    {
        return array_filter($this->allArticles, function ($article) use ($pageId) {
            return (int) $article->id_page === (int) $pageId;
        });
    }

    public function getFilteredArticles($options = [])
    {
        $options = array_merge([
            'id_page' => null,
            'home' => null,
            'excluded_ids' => [],
            'checked' => 1,
            'lang' => PMS_LANG_ID,
            'limit' => null,
            'offset' => 0,
            'current_time' => time(),
            'start_date' => null,
            'end_date' => null,
            'sort' => 'rank',
            'tag' => null
        ], is_array($options) ? $options : []);

        $excludedIds = array_map('intval', is_array($options['excluded_ids']) ? $options['excluded_ids'] : []);
        $currentTime = (int) $options['current_time'];
        $startDate = $this->toTimestamp($options['start_date']);
        $endDate = $this->toTimestamp($options['end_date']);
        $tag = is_numeric($options['tag']) ? (int) $options['tag'] : null;

        $filtered = array_filter($this->allArticles, function ($article) use (
            $options,
            $excludedIds,
            $currentTime,
            $startDate,
            $endDate,
            $tag
        ) {
            if (in_array((int) $article->id, $excludedIds, true)) return false;
            if ($options['checked'] !== null && (int) $article->checked !== (int) $options['checked']) return false;
            if ((int) $article->lang !== (int) $options['lang']) return false;
            if ($article->publish_date !== null && (int) $article->publish_date > $currentTime) return false;
            if ($article->unpublish_date !== null && (int) $article->unpublish_date <= $currentTime) return false;
            if ($options['id_page'] !== null && (int) $article->id_page !== (int) $options['id_page']) return false;
            if ($options['home'] !== null && (int) $article->home !== (int) $options['home']) return false;

            $lang = (int) $options['lang'];
            if (!$this->csvContainsOrEmpty($article->show_langs, $lang, true)) return false;
            if ($this->csvContainsOrEmpty($article->hide_langs, $lang, false)) return false;

            $articleDate = (int) ($article->publish_date ?: $article->add_date);
            if ($startDate !== null && $articleDate < $startDate) return false;
            if ($endDate !== null && $articleDate > $endDate) return false;
            if ($tag !== null && !in_array($tag, $this->csvIds($article->tags), true)) return false;

            return true;
        });

        if ($options['sort'] === 'latest') {
            uasort($filtered, function ($a, $b) {
                return (int) ($b->publish_date ?: $b->add_date) <=> (int) ($a->publish_date ?: $a->add_date);
            });
        } else {
            uasort($filtered, function ($a, $b) {
                return [(int) $a->rank, (int) $a->id] <=> [(int) $b->rank, (int) $b->id];
            });
        }

        $offset = max(0, (int) $options['offset']);
        $limit = $options['limit'] === null ? null : max(0, (int) $options['limit']);
        return array_slice($filtered, $offset, $limit, true);
    }

    public function filterArticlesByMonth($articles, $startMonth = null, $endMonth = null)
    {
        $start = $this->toTimestamp($startMonth);
        $end = $this->toTimestamp($endMonth);
        return array_filter($articles, function ($article) use ($start, $end) {
            $publishDate = (int) ($article->publish_date ?: $article->add_date);
            return (int) $article->checked === 1
                && ($article->publish_date === null || (int) $article->publish_date <= time())
                && ($article->unpublish_date === null || (int) $article->unpublish_date > time())
                && ($start === null || $publishDate >= $start)
                && ($end === null || $publishDate <= $end);
        });
    }

    public function getArticlesCountByMonth($pageId)
    {
        $months = [];
        $endMonth = mktime(23, 59, 59, (int) date('n'), (int) date('t'), (int) date('Y'));
        $articles = $this->filterArticlesByMonth(
            $this->getFilteredArticles(['id_page' => (int) $pageId]),
            null,
            $endMonth
        );

        foreach ($articles as $article) {
            $publishDate = (int) ($article->publish_date ?: $article->add_date);
            $month = mktime(0, 0, 0, (int) date('n', $publishDate), 1, (int) date('Y', $publishDate));
            $months[$month] = ($months[$month] ?? 0) + 1;
        }
        krsort($months);

        return $months;
    }

    private function attachFiles(array $articles)
    {
        [$in, $params] = $this->buildIdList(array_keys($articles), 'article_file');
        $params[':lang'] = (int) PMS_LANG_ID;
        $stmt = $this->pms_db->prepare(
            "SELECT id, id_item, file, label, type, `rank`
             FROM pm_article_file
             WHERE id_item IN ($in)
               AND lang = :lang
               AND checked = 1
               AND file != ''
               AND type IN ('image', 'other')
             ORDER BY id_item, `rank`, id"
        );
        if (!$stmt->execute($params)) return;

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $file) {
            $articleId = (int) $file['id_item'];
            if (!isset($articles[$articleId])) continue;
            $file['id'] = (int) $file['id'];
            $file['file'] = basename((string) $file['file']);
            if ($file['id'] <= 0 || $file['file'] === '') continue;
            if ($file['type'] === 'image') {
                $articles[$articleId]->images[] = $file;
            } elseif (preg_match('/\.(?:mp4|mov|webm)$/i', (string) $file['file'])) {
                $articles[$articleId]->videos[] = $file;
            }
        }
    }

    private function attachCommentCounts(array $articles)
    {
        [$in, $params] = $this->buildIdList(array_keys($articles), 'article_comment');
        $stmt = $this->pms_db->prepare(
            "SELECT id_item, COUNT(*) AS comment_count
             FROM pm_comment
             WHERE item_type = 'article' AND checked = 1 AND id_item IN ($in)
             GROUP BY id_item"
        );
        if (!$stmt->execute($params)) return;

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $articleId = (int) $row['id_item'];
            if (isset($articles[$articleId])) {
                $articles[$articleId]->num_comments = (int) $row['comment_count'];
            }
        }
    }

    private function attachTags(array $articles)
    {
        $tagIds = [];
        foreach ($articles as $article) {
            $tagIds = array_merge($tagIds, $this->csvIds($article->tags));
        }
        $tagIds = array_values(array_unique($tagIds));
        if (!$tagIds) return;

        [$in, $params] = $this->buildIdList($tagIds, 'tag');
        $params[':lang'] = (int) PMS_LANG_ID;
        $stmt = $this->pms_db->prepare(
            "SELECT id, value, `rank` FROM pm_tag
             WHERE id IN ($in) AND lang = :lang AND checked = 1
             ORDER BY `rank`, id"
        );
        if (!$stmt->execute($params)) return;

        $tags = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $tag) {
            $tags[(int) $tag['id']] = $tag;
        }
        foreach ($articles as $article) {
            foreach ($this->csvIds($article->tags) as $tagId) {
                if (isset($tags[$tagId])) {
                    $article->tags_values[] = $tags[$tagId];
                }
            }
        }
    }

    private function attachAuthors(array $articles)
    {
        $userIds = [];
        foreach ($articles as $article) {
            $userIds = array_merge($userIds, $this->csvIds((string) $article->users));
        }
        $userIds = array_values(array_unique($userIds));
        if (!$userIds) {
            return;
        }

        [$in, $params] = $this->buildIdList($userIds, 'article_author');
        $stmt = $this->pms_db->prepare(
            "SELECT id, login, firstname, lastname FROM pm_user
             WHERE id IN ($in) AND checked = 1"
        );
        if (!$stmt->execute($params)) {
            return;
        }

        $authors = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $author) {
            $authors[(int) $author['id']] = $author;
        }
        foreach ($articles as $article) {
            foreach ($this->csvIds((string) $article->users) as $userId) {
                if (isset($authors[$userId])) {
                    $article->authors[] = $authors[$userId];
                }
            }
        }
    }

    private function buildPath(Article $article, $page)
    {
        if (!empty($article->url)) {
            return (string) $article->url;
        }

        return rtrim((string) $page->path, '/') . '/' . rawurlencode((string) $article->alias);
    }

    private function buildIdList(array $ids, $prefix)
    {
        $placeholders = [];
        $params = [];
        foreach (array_values(array_unique(array_map('intval', $ids))) as $index => $id) {
            $placeholder = ':' . $prefix . '_' . $index;
            $placeholders[] = $placeholder;
            $params[$placeholder] = $id;
        }
        return [implode(', ', $placeholders), $params];
    }

    private function csvIds($value)
    {
        if (!is_string($value) || trim($value) === '') return [];
        return array_values(array_unique(array_filter(array_map('intval', explode(',', $value)), function ($id) {
            return $id > 0;
        })));
    }

    private function csvContainsOrEmpty($value, $needle, $emptyResult)
    {
        $ids = $this->csvIds((string) $value);
        return !$ids ? $emptyResult : in_array((int) $needle, $ids, true);
    }

    private function toTimestamp($value)
    {
        if ($value === null || $value === '') return null;
        if (is_numeric($value)) return (int) $value;
        $timestamp = strtotime((string) $value);
        return $timestamp === false ? null : $timestamp;
    }
}
