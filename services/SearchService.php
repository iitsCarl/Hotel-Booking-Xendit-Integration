<?php

namespace DevCarl\Services;

use DevCarl\Common\Utils\HtmlUtils;

/**
 * Search of the site: the published pages and articles of the language of the
 * page whose name, title, subtitle or text holds every word asked, the most
 * relevant first, each with a passage of its text around the words found.
 *
 * It works on the content the site context has already loaded for the page,
 * without a query of its own. Upper and lower case, and the accents of the
 * Latin letters, are the same to it: "fonctionnalites" finds "Fonctionnalités".
 */
final class SearchService
{
    /** Longest query read, in characters. */
    public const MAX_LENGTH = 100;
    /** Shortest word searched, in characters: shorter ones (a, of, le) would find every page. */
    public const MIN_WORD = 3;
    /** Words of a query searched at most. */
    public const MAX_WORDS = 6;
    /** Results shown at most. */
    public const MAX_RESULTS = 50;
    /** Length of the passage of a result, in characters. */
    public const EXCERPT_LENGTH = 220;
    /** Page models that are no answer to a search. */
    private const SKIPPED_MODELS = ['404', 'search'];
    /** Accented Latin letters and their letter: one character for one, so positions stay the same. */
    private const FOLD = [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'ā' => 'a', 'ă' => 'a', 'ą' => 'a',
        'ç' => 'c', 'ć' => 'c', 'č' => 'c', 'ď' => 'd', 'đ' => 'd',
        'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ē' => 'e', 'ė' => 'e', 'ę' => 'e', 'ě' => 'e',
        'ğ' => 'g', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ī' => 'i', 'į' => 'i', 'ı' => 'i',
        'ł' => 'l', 'ľ' => 'l', 'ñ' => 'n', 'ń' => 'n', 'ň' => 'n',
        'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ø' => 'o', 'ō' => 'o', 'ő' => 'o',
        'ŕ' => 'r', 'ř' => 'r', 'ś' => 's', 'š' => 's', 'ş' => 's', 'ș' => 's', 'ť' => 't', 'ţ' => 't', 'ț' => 't',
        'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ū' => 'u', 'ů' => 'u', 'ű' => 'u', 'ų' => 'u',
        'ý' => 'y', 'ÿ' => 'y', 'ź' => 'z', 'ż' => 'z', 'ž' => 'z'
    ];

    /**
     * The query as typed, without tags, its spaces joined, cut to its longest length.
     *
     * @param mixed $value
     */
    public static function query($value): string
    {
        if (!is_string($value)) {
            return '';
        }
        $value = trim((string) preg_replace('/\s+/u', ' ', strip_tags($value)));

        return mb_substr($value, 0, self::MAX_LENGTH, 'UTF-8');
    }

    /**
     * Words of a query, folded (lower case, without accents), once each.
     *
     * @return string[]
     */
    public static function words(string $query): array
    {
        $words = [];
        foreach (preg_split('/[\s,;:!?()"«»“”]+/u', self::fold($query)) ?: [] as $word) {
            $word = trim($word, ".'’-");
            if (mb_strlen($word, 'UTF-8') >= self::MIN_WORD) {
                $words[$word] = true;
            }
        }

        return array_slice(array_keys($words), 0, self::MAX_WORDS);
    }

    /**
     * Pages and articles that hold every word of a query, the most relevant first: a word in the title counts
     * more than a word in the text.
     *
     * @param iterable<object> $pages Published pages of the language (name, title, subtitle, text, page_model, path).
     * @param iterable<object> $articles Published articles of the language (title, subtitle, short_text, text, path).
     * @return array<int,array{type:string,title:string,path:string,excerpt:string}>
     */
    public static function search(string $query, iterable $pages, iterable $articles): array
    {
        $words = self::words($query);
        if ($words === []) {
            return [];
        }
        $found = [];
        foreach ($pages as $page) {
            if (in_array((string) ($page->page_model ?? ''), self::SKIPPED_MODELS, true)) {
                continue;
            }
            $title = trim((string) ($page->title ?? '')) !== '' ? (string) $page->title : (string) ($page->name ?? '');
            $found[] = self::match('page', $title, [(string) ($page->name ?? ''), $title, (string) ($page->subtitle ?? '')], (string) ($page->text ?? ''), (string) ($page->path ?? ''), $words);
        }
        foreach ($articles as $article) {
            $title = (string) ($article->title ?? '');
            $text = (string) ($article->short_text ?? '') . ' ' . (string) ($article->text ?? '');
            $found[] = self::match('article', $title, [$title, (string) ($article->subtitle ?? '')], $text, (string) ($article->path ?? ''), $words);
        }
        $found = array_values(array_filter($found));
        usort($found, static function (array $a, array $b): int {
            return [$b['score'], $a['title']] <=> [$a['score'], $b['title']];
        });

        return array_map(static function (array $result): array {
            unset($result['score']);
            return $result;
        }, array_slice($found, 0, self::MAX_RESULTS));
    }

    /**
     * Text of rich text, without its tags, its scripts and its entities, its spaces joined.
     */
    public static function plainText(string $html): string
    {
        $html = (string) preg_replace('#<(script|style|template)\b[^>]*>.*?</\1>#is', ' ', $html);
        // A tag stands for a space: "</h2><p>" separates two words.
        $text = html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * Passage of a text around the first word found, escaped, with the words found in <mark>.
     *
     * @param string[] $words Folded words.
     */
    public static function excerpt(string $text, array $words, int $length = self::EXCERPT_LENGTH): string
    {
        $folded = self::fold($text);
        $first = null;
        foreach ($words as $word) {
            $position = mb_strpos($folded, $word, 0, 'UTF-8');
            if ($position !== false && ($first === null || $position < $first)) {
                $first = $position;
            }
        }
        $total = mb_strlen($text, 'UTF-8');
        $start = $first === null ? 0 : max(0, $first - intdiv($length, 3));
        if ($start > 0) {
            // The passage starts at the beginning of a word.
            $space = mb_strpos($text, ' ', $start, 'UTF-8');
            $start = $space !== false && $space < (int) $first ? $space + 1 : $start;
        }
        $passage = mb_substr($text, $start, $length, 'UTF-8');
        $cut = $start + mb_strlen($passage, 'UTF-8') < $total;
        if ($cut) {
            $space = mb_strrpos($passage, ' ', 0, 'UTF-8');
            if ($space !== false && $space > intdiv($length, 2)) {
                $passage = mb_substr($passage, 0, $space, 'UTF-8');
            }
        }

        return ($start > 0 ? '…' : '') . self::mark($passage, $words) . ($cut ? '…' : '');
    }

    /**
     * A text escaped, with the words found in it in <mark>.
     *
     * @param string[] $words Folded words.
     */
    public static function mark(string $text, array $words): string
    {
        $folded = self::fold($text);
        $length = mb_strlen($text, 'UTF-8');
        // Folding keeps each character in its place; a text it would shift is shown without marks.
        if (mb_strlen($folded, 'UTF-8') !== $length) {
            return HtmlUtils::escape($text);
        }
        $marked = array_fill(0, $length, false);
        foreach ($words as $word) {
            $size = mb_strlen($word, 'UTF-8');
            $offset = 0;
            while ($size > 0 && ($position = mb_strpos($folded, $word, $offset, 'UTF-8')) !== false) {
                for ($i = $position; $i < $position + $size; $i++) {
                    $marked[$i] = true;
                }
                $offset = $position + $size;
            }
        }
        $html = '';
        $open = false;
        $characters = mb_str_split($text, 1, 'UTF-8');
        foreach ($characters as $i => $character) {
            if ($marked[$i] !== $open) {
                $html .= $marked[$i] ? '<mark>' : '</mark>';
                $open = $marked[$i];
            }
            $html .= HtmlUtils::escape($character);
        }

        return $html . ($open ? '</mark>' : '');
    }

    /**
     * Lower case, without the accents of the Latin letters.
     */
    public static function fold(string $text): string
    {
        return strtr(mb_strtolower($text, 'UTF-8'), self::FOLD);
    }

    /**
     * @param string[] $headings Name, title, subtitle.
     * @param string[] $words Folded words.
     * @return array{type:string,title:string,path:string,excerpt:string,score:int}|null
     */
    private static function match(string $type, string $title, array $headings, string $html, string $path, array $words): ?array
    {
        if (trim($path) === '' || trim($title) === '') {
            return null;
        }
        $heading = self::fold(implode(' ', $headings));
        $text = self::plainText($html);
        $folded = self::fold($text);
        $score = 0;
        foreach ($words as $word) {
            $inHeading = mb_strpos($heading, $word, 0, 'UTF-8') !== false;
            $inText = mb_substr_count($folded, $word, 'UTF-8');
            if (!$inHeading && $inText === 0) {
                return null;
            }
            $score += ($inHeading ? 10 : 0) + min($inText, 5);
        }

        return [
            'type' => $type,
            'title' => $title,
            'path' => $path,
            'excerpt' => self::excerpt($text, $words),
            'score' => $score
        ];
    }
}
