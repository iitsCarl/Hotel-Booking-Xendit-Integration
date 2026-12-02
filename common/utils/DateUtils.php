<?php

namespace DevCarl\Common\Utils;

/**
 * Class DateUtils
 * - strftime
 * - gmStrToTime
 * - gmTime
 */

class DateUtils
{
    /**
     * Formats a timestamp according to a strftime-like format and current locale.
     *
     * @param string $format The strftime-like format string.
     * @param int|string|null $timestamp The Unix timestamp, as read from the database; null for now.
     * @param bool $utc Whether to use UTC timezone.
     *
     * @return string The formatted date/time string, empty for a value that is not a timestamp.
     */
    public static function strftime($format, $timestamp = null, $utc = false)
    {
        $timestamp = $timestamp ?? time();
        if (!is_int($timestamp)) {
            if (!is_numeric($timestamp)) {
                return '';
            }
            $timestamp = (int) $timestamp;
        }
        $timezone = $utc ? 'UTC' : date_default_timezone_get();
        $locale = setlocale(LC_TIME, 0);

        if (!$locale || $locale === 'C') $locale = 'en_GB';

        $locale = preg_replace('/\..*$/', '', $locale);
        $locale = str_replace('-', '_', $locale);

        if (class_exists('\IntlDateFormatter')) {
            $intlFormat = self::strftimeToIntlFormat($format);

            $formatter = new \IntlDateFormatter(
                $locale,
                \IntlDateFormatter::NONE,
                \IntlDateFormatter::NONE,
                $timezone,
                \IntlDateFormatter::GREGORIAN,
                $intlFormat
            );

            $result = $formatter->format($timestamp);

            if ($result !== false) return $result;
        }

        $date = new \DateTime();
        $date->setTimestamp($timestamp);

        if ($utc) $date->setTimezone(new \DateTimeZone('UTC'));

        $formatMap = [
            '%a' => 'D',       '%A' => 'l',       '%b' => 'M',       '%B' => 'F',       '%c' => 'Y-m-d H:i:s',
            '%C' => 'Y',       '%d' => 'd',       '%D' => 'm/d/y',   '%e' => 'j',       '%F' => 'Y-m-d',
            '%g' => 'y',       '%G' => 'o',       '%h' => 'M',       '%H' => 'H',       '%I' => 'h',
            '%j' => 'z',       '%m' => 'm',       '%M' => 'i',       '%n' => "\n",      '%p' => 'A',
            '%P' => 'a',       '%r' => 'h:i:s A', '%R' => 'H:i',     '%S' => 's',       '%t' => "\t",
            '%T' => 'H:i:s',   '%u' => 'N',       '%U' => 'W',       '%V' => 'W',       '%w' => 'w',
            '%x' => 'Y-m-d',   '%X' => 'H:i:s',   '%y' => 'y',       '%Y' => 'Y',       '%z' => 'O',
            '%Z' => 'T',       '%%' => '%',
        ];

        return $date->format(strtr($format, $formatMap));
    }

    /**
     * Converts a strftime-like format to an ICU date format.
     *
     * @param string $format The strftime-like format.
     *
     * @return string The ICU date format.
     */
    private static function strftimeToIntlFormat($format)
    {
        $map = [
            '%%' => "'%'",     '%a' => 'EEE',     '%A' => 'EEEE',    '%b' => 'MMM',     '%h' => 'MMM',
            '%B' => 'MMMM',    '%c' => 'dd MMMM yyyy HH:mm:ss',      '%C' => 'yyyy',    '%d' => 'dd',      '%D' => 'MM/dd/yy',
            '%e' => 'd',       '%F' => 'yyyy-MM-dd',                  '%g' => 'yy',      '%G' => 'YYYY',    '%H' => 'HH',
            '%I' => 'hh',      '%j' => 'D',       '%m' => 'MM',      '%M' => 'mm',      '%n' => "\n",
            '%p' => 'a',       '%P' => 'a',       '%r' => 'hh:mm:ss a', '%R' => 'HH:mm', '%S' => 'ss',
            '%t' => "\t",      '%T' => 'HH:mm:ss', '%u' => 'e',      '%U' => 'w',       '%V' => 'ww',
            '%w' => 'e',       '%x' => 'dd/MM/yyyy',                 '%X' => 'HH:mm:ss', '%y' => 'yy',      '%Y' => 'yyyy',
            '%z' => 'Z',       '%Z' => 'z',
        ];
        return strtr($format, $map);
    }

    /**
     * Converts a date string to a Unix timestamp, using GMT time.
     *
     * @param string $date The date string.
     * @return int The Unix timestamp.
     */
    public static function gmStrToTime($date)
    {
        date_default_timezone_set('UTC');
        $time = strtotime($date.' GMT');
        date_default_timezone_set(PMS_TIME_ZONE);
        return $time;
    }

    /**
     * Returns the current Unix timestamp, adjusted to GMT.
     *
     * @return int The current Unix timestamp in GMT.
     */
    public static function gmTime()
    {
        date_default_timezone_set('UTC');
        $time = time();
        date_default_timezone_set(PMS_TIME_ZONE);
        return $time;
    }
}
