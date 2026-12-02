<?php

namespace DevCarl\Common\Utils;

class HtmlUtils
{
    public static function escape($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function normalizeMessage($value)
    {
        $message = (string) $value;
        $message = preg_replace('~<br\s*/?>~i', "\n", $message);
        $message = html_entity_decode($message, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $message = preg_replace('~<br\s*/?>~i', "\n", $message);
        return trim(strip_tags($message));
    }

    /**
     * The scripts of an HTML code, held until the visitor accepts a category of cookies: the cookie banner of the
     * theme runs the scripts of type text/plain whose data-consent category is accepted (analytics, marketing).
     *
     * @param string $html Code with its script tags.
     * @param string $category Category of the cookie banner.
     * @return string
     */
    public static function consentScripts($html, $category)
    {
        $attributes = ' type="text/plain" data-consent="' . self::escape($category) . '"';
        return (string) preg_replace_callback('/<script\b([^>]*)>/i', static function (array $tag) use ($attributes) {
            return '<script' . $attributes . preg_replace('/\s+type\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $tag[1]) . '>';
        }, (string) $html);
    }

    public static function url($value, $fallback = '#')
    {
        return self::escape(self::sanitizeUrl($value, $fallback));
    }

    public static function sanitizeUrl($value, $fallback = '#')
    {
        $value = trim((string) $value);
        if ($value === '' || strpos($value, '\\') !== false || preg_match('/[\x00-\x1F\x7F]/', $value)) {
            return $fallback;
        }

        if ($value[0] === '#' || $value[0] === '/' || $value[0] === '?') {
            return $value;
        }

        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));
        if ($scheme === '' || in_array($scheme, ['http', 'https', 'mailto', 'tel'], true)) {
            return $value;
        }

        return $fallback;
    }

    public static function classNames($value)
    {
        $classes = preg_split('/\s+/', trim((string) $value)) ?: [];
        $classes = array_filter($classes, function ($class) {
            return preg_match('/^[a-z0-9_-]+$/i', $class);
        });

        return implode(' ', $classes);
    }

    /**
     * Sanitize editor-managed HTML while retaining common layout and media tags.
     */
    public static function sanitizeRichText($html)
    {
        $html = (string) $html;
        if ($html === '') {
            return '';
        }
        if (!class_exists('\DOMDocument')) {
            return nl2br(self::escape(strip_tags($html)));
        }

        $allowedTags = array_fill_keys([
            'a', 'abbr', 'article', 'aside', 'b', 'blockquote', 'br', 'caption', 'code',
            'col', 'colgroup', 'dd', 'del', 'details', 'div', 'dl', 'dt', 'em',
            'figcaption', 'figure', 'footer', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
            'header', 'hr', 'i', 'iframe', 'img', 'ins', 'li', 'main', 'mark', 'nav',
            'ol', 'p', 'picture', 'pre', 'q', 's', 'section', 'small', 'source', 'span',
            'strong', 'sub', 'summary', 'sup', 'table', 'tbody', 'td', 'tfoot', 'th',
            'thead', 'time', 'tr', 'u', 'ul', 'video'
        ], true);
        $removeWithContent = array_fill_keys([
            'applet', 'base', 'embed', 'form', 'input', 'link', 'meta', 'object',
            'script', 'select', 'style', 'template', 'textarea'
        ], true);
        $globalAttributes = array_fill_keys(['class', 'dir', 'id', 'lang', 'role', 'style', 'title'], true);
        $tagAttributes = [
            'a' => ['href', 'rel', 'target'],
            'blockquote' => ['cite'],
            'col' => ['span'],
            'iframe' => ['allow', 'allowfullscreen', 'height', 'loading', 'src', 'width'],
            'img' => ['alt', 'height', 'loading', 'sizes', 'src', 'srcset', 'width'],
            'ol' => ['reversed', 'start', 'type'],
            'source' => ['media', 'sizes', 'src', 'srcset', 'type'],
            'table' => ['summary'],
            'td' => ['colspan', 'rowspan'],
            'th' => ['colspan', 'rowspan', 'scope'],
            'time' => ['datetime'],
            'video' => ['autoplay', 'controls', 'height', 'loop', 'muted', 'playsinline', 'poster', 'preload', 'width']
        ];

        $document = new \DOMDocument('1.0', 'UTF-8');
        $previousErrors = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML(
            '<?xml encoding="UTF-8"><div data-pms-sanitizer-root="1">' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previousErrors);
        if (!$loaded) {
            return nl2br(self::escape(strip_tags($html)));
        }

        $root = $document->getElementsByTagName('div')->item(0);
        if (!$root) {
            return '';
        }

        $sanitizeNode = function ($node) use (&$sanitizeNode, $allowedTags, $removeWithContent, $globalAttributes, $tagAttributes) {
            if ($node->nodeType !== XML_ELEMENT_NODE) {
                return;
            }

            $tag = strtolower($node->nodeName);
            if (!isset($allowedTags[$tag])) {
                $parent = $node->parentNode;
                if (!$parent) {
                    return;
                }
                if (isset($removeWithContent[$tag])) {
                    $parent->removeChild($node);
                    return;
                }
                $unknownChildren = [];
                foreach ($node->childNodes as $child) {
                    $unknownChildren[] = $child;
                }
                foreach ($unknownChildren as $child) {
                    $sanitizeNode($child);
                }
                while ($node->firstChild) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);
                return;
            }

            $children = [];
            foreach ($node->childNodes as $child) {
                $children[] = $child;
            }
            foreach ($children as $child) {
                $sanitizeNode($child);
            }

            $attributes = [];
            foreach ($node->attributes as $attribute) {
                $attributes[] = $attribute->name;
            }
            foreach ($attributes as $name) {
                $lowerName = strtolower($name);
                $allowed = isset($globalAttributes[$lowerName])
                    || strpos($lowerName, 'aria-') === 0
                    || in_array($lowerName, $tagAttributes[$tag] ?? [], true);
                if (!$allowed || strpos($lowerName, 'on') === 0 || $lowerName === 'srcdoc') {
                    $node->removeAttribute($name);
                    continue;
                }

                $value = trim((string) $node->getAttribute($name));
                if ($lowerName === 'class') {
                    $value = self::classNames($value);
                } elseif ($lowerName === 'id') {
                    $value = preg_match('/^[a-z][a-z0-9_:-]*$/i', $value) ? $value : '';
                } elseif ($lowerName === 'style') {
                    $value = self::sanitizeStyle($value);
                } elseif (in_array($lowerName, ['href', 'cite'], true)) {
                    $value = self::sanitizeUrl($value, '');
                } elseif (in_array($lowerName, ['src', 'poster'], true)) {
                    $value = self::sanitizeResourceUrl($value);
                } elseif ($lowerName === 'srcset') {
                    $value = self::sanitizeSrcset($value);
                } elseif ($lowerName === 'sizes') {
                    $value = strlen($value) <= 500 && preg_match('/^[a-z0-9\s(),.:%+\-\/]*$/i', $value) ? $value : '';
                } elseif (in_array($lowerName, ['width', 'height', 'colspan', 'rowspan', 'span', 'start'], true)) {
                    $value = ctype_digit($value) ? (string) min(10000, (int) $value) : '';
                } elseif ($lowerName === 'target') {
                    $value = in_array($value, ['_blank', '_self'], true) ? $value : '';
                } elseif (preg_match('/[\x00-\x1F\x7F]/', $value)) {
                    $value = '';
                }

                if ($tag === 'iframe' && $lowerName === 'src' && !self::isAllowedEmbedUrl($value)) {
                    $value = '';
                }
                if ($value === '' && !in_array($lowerName, ['allowfullscreen', 'autoplay', 'controls', 'loop', 'muted', 'playsinline', 'reversed'], true)) {
                    $node->removeAttribute($name);
                } else {
                    $node->setAttribute($name, $value);
                }
            }

            if ($tag === 'a' && $node->getAttribute('target') === '_blank') {
                $node->setAttribute('rel', 'noopener noreferrer');
            }
            if ($tag === 'iframe' && !$node->hasAttribute('src')) {
                $node->parentNode->removeChild($node);
            }
        };

        $children = [];
        foreach ($root->childNodes as $child) {
            $children[] = $child;
        }
        foreach ($children as $child) {
            $sanitizeNode($child);
        }

        $result = '';
        foreach ($root->childNodes as $child) {
            $result .= $document->saveHTML($child);
        }
        return $result;
    }

    private static function sanitizeResourceUrl($value)
    {
        $value = trim((string) $value);
        if ($value === '' || strpos($value, '\\') !== false || preg_match('/[\x00-\x1F\x7F]/', $value)) {
            return '';
        }
        if ($value[0] === '/' || $value[0] === '.') {
            return $value;
        }
        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));
        return $scheme === '' || in_array($scheme, ['http', 'https'], true) ? $value : '';
    }

    /**
     * Keep only srcset candidates made of a safe URL and a width or density
     * descriptor. URLs containing commas are dropped rather than guessed.
     */
    private static function sanitizeSrcset($srcset)
    {
        $candidates = [];
        foreach (explode(',', (string) $srcset) as $candidate) {
            $parts = preg_split('/\s+/', trim($candidate));
            if (!$parts || $parts[0] === '' || count($parts) > 2) {
                continue;
            }
            $url = self::sanitizeResourceUrl($parts[0]);
            $descriptor = $parts[1] ?? '';
            if ($url === '' || ($descriptor !== '' && !preg_match('/^\d+(?:\.\d+)?[wx]$/', $descriptor))) {
                continue;
            }
            $candidates[] = trim($url . ' ' . $descriptor);
            if (count($candidates) >= 20) {
                break;
            }
        }

        return implode(', ', $candidates);
    }

    private static function sanitizeStyle($style)
    {
        $style = preg_replace('/[\x00-\x1F\x7F]/', '', (string) $style);
        if (
            strlen($style) > 2000
            || preg_match('/(?:expression\s*\(|url\s*\(|@import|behavior\s*:|-moz-binding|[\\{}<>@]|\/\*)/i', $style)
        ) {
            return '';
        }

        $allowedProperties = [
            'aspect-ratio', 'background-color', 'border', 'border-bottom', 'border-color',
            'border-left', 'border-radius', 'border-right', 'border-style', 'border-top',
            'border-width', 'clear', 'color', 'display', 'float', 'font-family', 'font-size',
            'font-style', 'font-weight', 'height', 'letter-spacing', 'line-height',
            'list-style-position', 'list-style-type', 'margin', 'margin-bottom', 'margin-left',
            'margin-right', 'margin-top', 'max-height', 'max-width', 'min-height', 'min-width',
            'object-fit', 'opacity', 'overflow', 'padding', 'padding-bottom', 'padding-left',
            'padding-right', 'padding-top', 'text-align', 'text-decoration', 'text-indent',
            'text-transform', 'vertical-align', 'white-space', 'width', 'word-break'
        ];
        $declarations = [];
        foreach (explode(';', $style) as $declaration) {
            $parts = explode(':', $declaration, 2);
            if (count($parts) !== 2) {
                continue;
            }
            $property = strtolower(trim($parts[0]));
            $value = trim($parts[1]);
            if (
                !in_array($property, $allowedProperties, true)
                || $value === ''
                || strlen($value) > 200
                || preg_match('/[\x00-\x1F\x7F\\{}<>@]/', $value)
            ) {
                continue;
            }
            $declarations[] = $property . ': ' . $value;
        }

        return implode('; ', $declarations);
    }

    private static function isAllowedEmbedUrl($url)
    {
        $parts = parse_url((string) $url);
        if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
            return false;
        }
        $host = strtolower((string) ($parts['host'] ?? ''));
        return in_array($host, [
            'player.vimeo.com',
            'www.youtube.com',
            'www.youtube-nocookie.com',
            'youtube.com',
            'youtube-nocookie.com'
        ], true);
    }
}
