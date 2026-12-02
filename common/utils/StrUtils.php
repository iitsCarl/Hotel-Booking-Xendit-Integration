<?php

namespace DevCarl\Common\Utils;

/**
 * Class StrUtils
 * - cleanAccent
 * - mbSubstrReplace
 * - highlight
 * - textFormat
 * - formatString
 * - formatSearch
 * - strTrunc
 * - br2nl
 * - ripTags
 * - closeHtmlTags
 * - wrapSentence
 * - htmlAccents
 * - getAltText
 * - countLabel
 * - getInitials
 * - formatPrice
 */

class StrUtils
{
    /**
     * Closes any unclosed HTML tags in a string.
     *
     * @param string $text The HTML string.
     * @return string The string with closed HTML tags.
     */
    public static function closeHtmlTags($text)
    {
        preg_match_all('/<[^>]*>/', $text, $tags);
        $list = [];
        foreach ($tags[0] as $tag) {
            if ($tag[1] != '/') {
                preg_match('/<([a-z]+[0-9]*)/i', $tag, $type);
                if (isset($type[1])) $list[] = $type[1];
            } else {
                preg_match('/<\/([a-z]+[0-9]*)/i', $tag, $type);
                for ($i = count($list) - 1; $i >= 0; $i--) {
                    if ($list[$i] == $type[1]) $list[$i] = '';
                }
            }
        }
        $closed_tags = '';
        for ($i = count($list) - 1; $i >= 0; $i--) {
            if ($list[$i] != '' && $list[$i] != 'br') {
                $closed_tags .= '</' . $list[$i] . '>';
            }
        }
        return ($text . $closed_tags);
    }

    /**
     * Truncate a string to the specified length while preserving HTML tags.
     *
     * @param string $text The string to truncate.
     * @param int $length The maximum text length.
     * @param bool $html Whether the string contains HTML.
     * @param string $ending The string to append after truncation.
     * @param bool $exact Whether to truncate at the exact length or at the previous word.
     *
     * @return string The truncated string.
     */
    public static function strTrunc($text, $length, $html = true, $ending = '...', $exact = false)
    {
        if ($length <= 0) {
            return $ending;
        }

        $normalizeText = static function ($value) {
            return preg_replace('/\s+/u', ' ', $value);
        };

        if (!$html) {
            $plainText = $normalizeText(strip_tags($text));

            if (mb_strlen($plainText) <= $length) {
                return $plainText;
            }

            $result = mb_substr($plainText, 0, $length);

            if (!$exact) {
                $spacePos = mb_strrpos($result, ' ');
                if ($spacePos !== false) {
                    $result = mb_substr($result, 0, $spacePos);
                }
            }

            return rtrim($result) . $ending;
        }

        $plainText = $normalizeText(strip_tags($text));

        if (mb_strlen($plainText) <= $length) {
            return $text;
        }

        $cutLength = $length;

        if (!$exact) {
            $preview = mb_substr($plainText, 0, $length);
            $spacePos = mb_strrpos($preview, ' ');

            if ($spacePos !== false) {
                $cutLength = $spacePos;
            }
        }

        preg_match_all('/(<[^>]+>|[^<]+)/u', $text, $tokens);

        $result = '';
        $textLength = 0;
        $openTags = [];
        $voidTags = [
            'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input',
            'link', 'meta', 'param', 'source', 'track', 'wbr'
        ];

        foreach ($tokens[0] as $token) {
            if (str_starts_with($token, '<')) {
                $result .= $token;

                if (preg_match('/^<\s*\/\s*([a-z][a-z0-9:-]*)\s*>$/i', $token, $matches)) {
                    $tagName = strtolower($matches[1]);

                    for ($i = count($openTags) - 1; $i >= 0; $i--) {
                        if ($openTags[$i] === $tagName) {
                            array_splice($openTags, $i, 1);
                            break;
                        }
                    }

                    continue;
                }

                if (preg_match('/^<\s*([a-z][a-z0-9:-]*)\b[^>]*>$/i', $token, $matches)) {
                    $tagName = strtolower($matches[1]);
                    $isSelfClosing = preg_match('/\/\s*>$/', $token);

                    if (!$isSelfClosing && !in_array($tagName, $voidTags, true)) {
                        $openTags[] = $tagName;
                    }
                }

                continue;
            }

            $tokenText = $normalizeText($token);
            $tokenLength = mb_strlen($tokenText);
            $remaining = $cutLength - $textLength;

            if ($remaining <= 0) {
                break;
            }

            if ($tokenLength <= $remaining) {
                $result .= $tokenText;
                $textLength += $tokenLength;
                continue;
            }

            $result .= rtrim(mb_substr($tokenText, 0, $remaining)) . $ending;
            $textLength += $remaining;

            break;
        }

        if (!str_ends_with($result, $ending)) {
            $result = rtrim($result) . $ending;
        }

        for ($i = count($openTags) - 1; $i >= 0; $i--) {
            $result .= '</' . $openTags[$i] . '>';
        }

        return $result;
    }

    /**
     * Removes accents from a string.
     *
     * @param string $str The input string.
     * @return string The string with accents removed.
     */
    public static function cleanAccent($str)
    {
        $unwanted_array = [
            'Š' => 'S', 'š' => 's', 'Ž' => 'Z', 'ž' => 'z', 'À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'Å' => 'A', 'Æ' => 'A', 'Ç' => 'C', 'È' => 'E', 'É' => 'E',
            'Ê' => 'E', 'Ë' => 'E', 'Ì' => 'I', 'Í' => 'I', 'Î' => 'I', 'Ï' => 'I', 'Ñ' => 'N', 'Ò' => 'O', 'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O', 'Ø' => 'O', 'Ù' => 'U',
            'Ú' => 'U', 'Û' => 'U', 'Ü' => 'U', 'Ý' => 'Y', 'Þ' => 'B', 'ß' => 's', 'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'æ' => 'a', 'ç' => 'c',
            'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ð' => 'o', 'ñ' => 'n', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o',
            'ö' => 'o', 'ø' => 'o', 'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ý' => 'y', 'þ' => 'b', 'ÿ' => 'y', 'Ğ' => 'G', 'İ' => 'I', 'Ş' => 'S', 'ğ' => 'g', 'ı' => 'i', 'ş' => 's', 'ü' => 'u'
        ];
        return strtr($str, $unwanted_array);
    }

    /**
     * Multibyte-safe version of substr_replace for strings and arrays.
     *
     * @param string|array $string The input string or array.
     * @param string|array $replacement The replacement string or array.
     * @param int|array $start The starting position.
     * @param int|array|null $length The length to replace (optional).
     * @return string|array The modified string or array.
     */
    public static function mbSubstrReplace($string, $replacement, $start, $length = null)
    {
        if (is_array($string)) {
            $num = count($string);
            $replacement = is_array($replacement) ? array_slice($replacement, 0, $num) : array_pad([$replacement], $num, $replacement);

            if (is_array($start)) {
                $start = array_slice($start, 0, $num);
                foreach ($start as $key => $value) {
                    $start[$key] = is_int($value) ? $value : 0;
                }
            } else {
                $start = array_pad([$start], $num, $start);
            }

            if (!isset($length)) $length = array_fill(0, $num, 0);
            elseif (is_array($length)) {
                $length = array_slice($length, 0, $num);
                foreach ($length as $key => $value) {
                    $length[$key] = isset($value) ? (is_int($value) ? $value : $num) : 0;
                }
            } else {
                $length = array_pad([$length], $num, $length);
            }

            return array_map([__CLASS__, __FUNCTION__], $string, $replacement, $start, $length);
        }

        preg_match_all('/./us', (string)$string, $smatches);
        preg_match_all('/./us', (string)$replacement, $rmatches);
        if ($length === null) $length = mb_strlen($string);
        array_splice($smatches[0], $start, $length, $rmatches[0]);
        return join($smatches[0]);
    }

    /**
     * Highlights all occurrences of a needle in the haystack string.
     *
     * @param string $haystack The string to search within.
     * @param string $needle The string to search for.
     * @param string $startTag The opening tag for the highlight (optional).
     * @param string $endTag The closing tag for the highlight (optional).
     * @return string The modified string with highlights.
     */
    public static function highlight($haystack, $needle, $startTag = '<b>', $endTag = '</b>')
    {
        $needles = explode(' ', $needle);
        $haystack_format = self::formatString($haystack);
        $startTagLen = mb_strlen($startTag);
        $endTagLen = mb_strlen($endTag);

        foreach ($needles as $needle) {
            $needle = mb_strtoupper(self::cleanAccent($needle));
            $offset = 0;
            $len = mb_strlen($needle);
            while (($pos = mb_strpos($haystack_format, $needle, $offset)) !== false) {
                $offset = $pos + $startTagLen + $len;
                $haystack = self::mbSubstrReplace($haystack, $startTag, $pos, 0);
                $haystack = self::mbSubstrReplace($haystack, $endTag, $pos + $startTagLen + $len, 0);

                $haystack_format = self::mbSubstrReplace($haystack_format, $startTag, $pos, 0);
                $haystack_format = self::mbSubstrReplace($haystack_format, $endTag, $pos + $startTagLen + $len, 0);
                $offset += $endTagLen;
            }
        }
        return $haystack;
    }

    /**
     * Formats a string, replacing accents, applying lower/upper case, and removing non-alphanumeric characters.
     *
     * @param string $str The input string.
     * @param bool $tolower Whether to convert the string to lowercase (optional).
     * @param string $sep The separator to replace non-alphanumeric characters (optional).
     * @return string The formatted string.
     */
    public static function textFormat($str, $tolower = true, $sep = '-')
    {
        $str = self::cleanAccent($str);
        $str = preg_replace('/([^a-z0-9]+)/i', $sep, $str);
        $str = preg_replace('/' . $sep . '[' . $sep . ']+/', $sep, $str);
        $str = trim($str, $sep);
        if ($tolower) {
            $str = strtolower($str);
        }
        $str = mb_convert_encoding($str, 'UTF-8');
        return $str;
    }

    /**
     * Formats a string by optionally removing accents and converting it to uppercase.
     *
     * @param string $str The input string.
     * @param bool $accents Whether to remove accents (optional).
     * @param bool $alpha Whether to remove non-alphanumeric characters (optional).
     * @return string The formatted string.
     */
    public static function formatString($str, $accents = true, $alpha = false)
    {
        if ($accents) {
            $str = self::cleanAccent($str);
        }
        if ($alpha) {
            $str = preg_replace('/([^a-z0-9]+)/i', ' ', $str);
        }
        $str = mb_strtoupper($str, 'UTF-8');
        $str = preg_replace('/\s\s+/', ' ', $str);
        return $str;
    }

    /**
     * Prepares and formats a search query, ensuring it meets a minimum length.
     *
     * @param string $needle The search query.
     * @param int $len_min The minimum length of each word in the query (optional).
     * @return array An array containing the formatted query and its individual words.
     */
    public static function formatSearch($needle, $len_min = 3)
    {
        $needle = mb_strtoupper(self::cleanAccent($needle), 'UTF-8');
        $needle = preg_replace('/([^[:alnum:]_\-\']+)/ui', ' ', $needle);

        $needles = preg_split('/\s+/', $needle);

        $needle .= ' ' . preg_replace('/[_\-\']/', ' ', $needle);
        $needle = trim(preg_replace('/\s\s+/', ' ', $needle));

        $needles += preg_split('/\s+/', $needle);

        foreach ($needles as $i => $ndl) {
            if (mb_strlen($ndl) < $len_min) {
                $needles[$i] = '';
            }
        }

        $needles = array_values(array_filter(array_unique($needles)));

        $needle = implode(' ', $needles);

        return [$needle, $needles];
    }

    /**
     * Replaces all <br> tags in a string with newlines.
     *
     * @param string $str The input string.
     * @return string The string with <br> tags replaced by newlines.
     */
    public static function br2nl($str)
    {
        return preg_replace('/\<br\s*\/?\>/i', "\n", $str);
    }

    /**
     * Strips HTML tags from a string and decodes HTML entities. A block
     * (paragraph, heading, list item, cell…) ends a word: "<h2>Day one</h2>
     * <p>Start early" reads "Day one Start early", not "Day oneStart early".
     *
     * @param string $str The input string.
     * @return string The cleaned string.
     */
    public static function ripTags($str)
    {
        $str = self::br2nl(html_entity_decode((string) $str, ENT_COMPAT, 'UTF-8'));
        $str = preg_replace('#</?(?:address|article|aside|blockquote|dd|div|dl|dt|figcaption|figure|footer|h[1-6]|header|hr|li|ol|p|pre|section|table|td|th|tr|ul)\b[^>]*>#i', ' ', $str);
        $str = preg_replace('/<[^>]*>/', '', $str);
        $str = preg_replace('/\s/', ' ', $str);
        $str = preg_replace('/\s\s+/', ' ', $str);

        return trim($str);
    }

    /**
     * Wraps sentences containing the needle in the haystack string, with context.
     *
     * @param string $haystack The text to search in.
     * @param string $needle The search query.
     * @param int $numWords The number of words around the match to include (optional).
     * @param int $numOccur The maximum number of occurrences to wrap (optional).
     * @return string|bool The wrapped text or false if no match.
     */
    public static function wrapSentence($haystack, $needle, $numWords = 5, $numOccur = 3)
    {
        $search = self::formatSearch($needle);
        $needle = $search[0];
        $needles = $search[1];

        $haystack = self::ripTags($haystack);
        $words = preg_split('/\s+/', $haystack);
        $words_format = preg_split('/\s+/', self::formatString($haystack));

        $found_words = array();
        foreach ($needles as $i => $ndl) {
            $found_words += preg_grep('/^.*\'' . $ndl . '.*|^' . $ndl . '.*/', $words_format);
        }

        $found_pos = array_keys($found_words);
        $found_count = count($found_pos);
        $count_words = count($words);

        if ($found_count > 0) {
            if ($found_count < $numOccur) $numOccur = $found_count;
            $out = '';
            $start_next = null;
            $pre_start_next = null;
            for ($i = 0; $i < $numOccur; $i++) {
                $pos = $found_pos[$i];
                $length = null;
                $post_end = null;
                $pre_start = null;

                if (is_null($start_next)) $start = ($pos - $numWords > 0) ? $pos - $numWords : 0;
                else $start = $start_next;

                if (is_null($pre_start_next)) $pre_start = ($start > 0) ? ' ... ' : '';
                else $pre_start = $pre_start_next;

                $start_next = null;
                $pre_start_next = null;

                if (($i + 1) < $numOccur) {
                    $pos_next = $found_pos[$i + 1];
                    if (($pos_next - $pos - 1) <= $numWords) {
                        $length = $pos - $start + 1;
                        $start_next = $pos + 1;
                        $post_end = '';
                        $pre_start_next = ' ';
                    } elseif (($pos_next - $pos - 1) < ($numWords * 2)) {
                        $length = ($pos_next - $numWords > 0) ? $pos_next - $numWords - $pos : 0;
                        $post_end = '';
                        $pre_start_next = ' ';
                    } elseif (($pos_next - $pos - 1) == ($numWords * 2)) {
                        $post_end = '';
                        $pre_start_next = ' ';
                    } else {
                        $post_end = ' ... ';
                        $pre_start_next = '';
                    }
                }

                if (is_null($length)) $length = (($pos + ($numWords + 1) < $count_words) ? $pos + ($numWords + 1) : $count_words) - $start;
                $slice = array_slice($words, $start, $length);

                if (is_null($post_end)) $post_end = ($pos + ($numWords + 1) < $count_words) ? ' ... ' : '';

                $out .= $pre_start . implode(' ', $slice) . $post_end;
            }
            return self::highlight($out, $needle);
        } else {
            return false;
        }
    }

    /**
     * Converts special HTML characters to their accented equivalents.
     *
     * @param string $text The input text.
     * @param int $flags The HTML entity decode flags (optional).
     * @param string $charset The character set to use (optional).
     * @return string The decoded text.
     */
    public static function htmlAccents($text, $flags = ENT_NOQUOTES, $charset = 'UTF-8')
    {
        $text = htmlentities($text, $flags, $charset);
        $text = htmlspecialchars_decode($text);
        return $text;
    }

    /**
     * Formats a price according to the specified currency.
     *
     * @param float $price The price value.
     * @param string $currency The currency sign (optional).
     * @param string|null $code ISO code of the currency, that chosen by the visitor by default. The
     *                          administration passes that of the main currency, with its sign.
     * @return string The formatted price.
     */
    public static function formatPrice($price, $currency = PMS_CURRENCY_SIGN, $code = null)
    {
        $code = is_string($code) && preg_match('/^[A-Z]{3}$/', $code) ? $code : PMS_CURRENCY_CODE;
        if (function_exists('numfmt_format_currency')) {
            $fmt = new \NumberFormatter(PMS_LOCALE, \NumberFormatter::CURRENCY);
            return $fmt->formatCurrency($price, $code);
        } else {
            $formattedPrice = str_replace('.00', '', number_format($price, 2, '.', ','));
            if (defined('PMS_CURRENCY_POS') && PMS_CURRENCY_POS === 'after') {
                return $formattedPrice . $currency;
            } else {
                return $currency . $formattedPrice;
            }
        }
    }

    /**
     * Retrieves the appropriate singular or plural string based on the value.
     *
     * @param string $singular The singular form of the string.
     * @param string $plural The plural form of the string.
     * @param int $value The value to check.
     * @param string $mode The case mode ('lc' for lowercase, 'uc' for uppercase).
     * @return string The appropriate singular or plural string.
     */
    public static function getAltText($singular, $plural, $value, $mode = 'lc')
    {
        $mode = ($mode == 'lc') ? MB_CASE_LOWER : MB_CASE_TITLE;
        $string = ($value > 1) ? $plural : $singular;
        return mb_convert_case($string, $mode, 'UTF-8');
    }

    /**
     * The text that goes after a number: the singular one for a single item, the plural one otherwise
     * ("1 comment", "0 comments", "3 comments").
     *
     * @param int|string $count The number of items.
     * @param string $singular The text for one item.
     * @param string $plural The text for any other number.
     * @return string
     */
    public static function countLabel($count, $singular, $plural)
    {
        return (int) $count === 1 ? (string) $singular : (string) $plural;
    }

    /**
     * Retrieves the initials from a string, up to a certain limit.
     *
     * @param string $input The input string.
     * @param int $limit The maximum number of initials to return.
     * @param string $mode The case mode ('uc' for uppercase, 'lc' for lowercase).
     * @return string The initials of the input string.
     */
    public static function getInitials($input, $limit = 3, $mode = 'uc')
    {
        $wds = explode(' ', $input);
        $nb_wds = count($wds);
        $initials = '';
        foreach ($wds as $i => $wd) {
            if ($i + 1 > $limit) break;
            $initials .= substr($wd, 0, 1);
        }
        $mode = ($mode == 'uc') ? MB_CASE_UPPER : MB_CASE_LOWER;
        return mb_convert_case($initials, $mode, 'UTF-8');
    }

    /**
     * Encode HTML entities if HTML tags are detected, handle non-string inputs
     *
     * @param mixed $input The input to be checked (string, array, null, etc.)
     * @return mixed The processed string or the input value as is if not a string
     */
    public static function encodeIfHtml($input)
    {
        if (is_string($input)) {
            if ($input !== strip_tags($input)) {
                return htmlentities($input, ENT_QUOTES, 'UTF-8');
            }
            return $input;
        }
        return $input;
    }
}
