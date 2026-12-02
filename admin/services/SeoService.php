<?php

namespace DevCarl\Admin\Services;

use PDO;

class SeoService
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function check($module, $itemId, $languageId, array $values)
    {
        if (!in_array($module, ['page', 'article'], true)) {
            throw new \InvalidArgumentException('Unsupported SEO module.');
        }

        $language = $this->language($languageId);
        if (!$language) throw new \InvalidArgumentException('Unknown language.');

        $rows = $this->rows($module, $languageId, $itemId);
        $title = $this->effectiveTitle($module, $values, $languageId);
        $description = $this->effectiveDescription($module, $values);
        $alias = $this->normalize((string) ($values['alias'] ?? ''));
        $pageId = max(0, (int) ($values['id_page'] ?? 0));
        $customUrl = trim((string) ($values['url'] ?? ''));

        $duplicates = ['title' => [], 'description' => [], 'alias' => []];
        foreach ($rows as $row) {
            $candidateTitle = $this->effectiveTitle($module, $row, $languageId);
            $candidateDescription = $this->effectiveDescription($module, $row);
            if ($title !== '' && $candidateTitle === $title) $duplicates['title'][] = $this->summary($row);
            if ($description !== '' && $candidateDescription === $description) $duplicates['description'][] = $this->summary($row);

            $candidateAlias = $this->normalize((string) ($row['alias'] ?? ''));
            $sameLocation = $module === 'page' || (int) ($row['id_page'] ?? 0) === $pageId;
            if ($customUrl === '' && $alias !== '' && $sameLocation && $candidateAlias === $alias) {
                $duplicates['alias'][] = $this->summary($row);
            }
        }

        return [
            'duplicates' => $duplicates,
            'resolved' => [
                'path' => $this->resolvedPath($module, $language, $values),
                'title' => $this->displayTitle($module, $values, $languageId)
            ]
        ];
    }

    private function rows($module, $languageId, $itemId)
    {
        if ($module === 'page') {
            $sql = 'SELECT id, name, title, title_tag, alias, descr, text FROM pm_page WHERE lang = :lang AND id <> :id';
        } else {
            $sql = 'SELECT a.id, a.title, a.title_tag, a.alias, a.descr, a.short_text, a.text, a.url, a.id_page,
                           p.title AS page_title, p.title_tag AS page_title_tag, p.alias AS page_alias
                    FROM pm_article a
                    LEFT JOIN pm_page p ON p.id = a.id_page AND p.lang = a.lang
                    WHERE a.lang = :lang AND a.id <> :id';
        }
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':lang' => (int) $languageId, ':id' => (int) $itemId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function language($languageId)
    {
        $stmt = $this->db->prepare('SELECT id, tag FROM pm_lang WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => (int) $languageId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function parentPage($pageId, $languageId)
    {
        if ((int) $pageId <= 0) return [];
        $stmt = $this->db->prepare('SELECT title, title_tag, alias FROM pm_page WHERE id = :id AND lang = :lang LIMIT 1');
        $stmt->execute([':id' => (int) $pageId, ':lang' => (int) $languageId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    private function effectiveTitle($module, array $row, $languageId)
    {
        $seoTitle = trim((string) ($row['title_tag'] ?? ''));
        if ($seoTitle !== '') return $this->normalize($seoTitle);
        $title = trim((string) ($row['title'] ?? $row['name'] ?? ''));
        if ($module === 'article') {
            $parent = isset($row['page_title']) ? $row : $this->parentPage($row['id_page'] ?? 0, $languageId);
            $parentTitle = trim((string) ($parent['page_title_tag'] ?? $parent['title_tag'] ?? ''))
                ?: trim((string) ($parent['page_title'] ?? $parent['title'] ?? ''));
            if ($parentTitle !== '') $title .= ' - ' . $parentTitle;
        }
        return $this->normalize($title);
    }

    private function displayTitle($module, array $row, $languageId)
    {
        $seoTitle = trim((string) ($row['title_tag'] ?? ''));
        if ($seoTitle !== '') return $seoTitle;
        $title = trim((string) ($row['title'] ?? $row['name'] ?? ''));
        if ($module === 'article') {
            $parent = $this->parentPage($row['id_page'] ?? 0, $languageId);
            $parentTitle = trim((string) ($parent['title_tag'] ?? '')) ?: trim((string) ($parent['title'] ?? ''));
            if ($parentTitle !== '') $title .= ' - ' . $parentTitle;
        }
        return $title;
    }

    private function effectiveDescription($module, array $row)
    {
        $description = trim((string) ($row['descr'] ?? ''));
        if ($description === '') {
            $description = $module === 'article'
                ? (trim((string) ($row['short_text'] ?? '')) ?: (string) ($row['text'] ?? ''))
                : (string) ($row['text'] ?? '');
            $description = $this->excerpt($description, 160);
        }
        return $this->normalize($description);
    }

    private function excerpt($value, $length)
    {
        $text = html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        if (mb_strlen($text, 'UTF-8') <= $length) return $text;
        return rtrim(mb_substr($text, 0, $length - 1, 'UTF-8')) . '…';
    }

    private function resolvedPath($module, array $language, array $values)
    {
        if ($module === 'article' && trim((string) ($values['url'] ?? '')) !== '') {
            return trim((string) $values['url']);
        }
        $prefix = defined('PMS_LANG_ENABLED') && PMS_LANG_ENABLED ? trim((string) $language['tag'], '/') . '/' : '';
        $alias = trim((string) ($values['alias'] ?? ''), '/');
        if ($module === 'article') {
            $parent = $this->parentPage($values['id_page'] ?? 0, $language['id']);
            $parentAlias = trim((string) ($parent['alias'] ?? ''), '/');
            return $prefix . ($parentAlias !== '' ? $parentAlias . '/' : '') . $alias;
        }
        return $prefix . $alias;
    }

    private function summary(array $row)
    {
        return ['id' => (int) $row['id'], 'label' => (string) ($row['title'] ?? $row['name'] ?? '')];
    }

    private function normalize($value)
    {
        $text = html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        return mb_strtolower($text, 'UTF-8');
    }
}
