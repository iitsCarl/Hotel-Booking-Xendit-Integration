<?php

namespace DevCarl\Extensions\Multiresorts\Admin\Rates;

/**
 * Dates and amounts of the rates screen in the language of the
 * administration. Returns plain strings, escaped by the view.
 */
final class RatesFormat
{
    /** @var string */
    private $locale;
    /** @var array<string,\IntlDateFormatter> */
    private $formatters = [];

    public function __construct(?string $locale = null)
    {
        $this->locale = $locale ?? self::adminLocale();
    }

    /**
     * Locale of the administration language file (fr.ini => fr).
     */
    public static function adminLocale(): string
    {
        $file = defined('PMS_ADMIN_LANG_FILE') ? basename((string) PMS_ADMIN_LANG_FILE, '.ini') : 'en';
        return preg_match('/^[a-z]{2,3}(?:[_-][A-Za-z0-9]{2,8})?$/', $file) ? str_replace('-', '_', $file) : 'en';
    }

    public function locale(): string
    {
        return $this->locale;
    }

    /**
     * "12 Jul" or "12 Jul 2026".
     */
    public function date(string $date, bool $withYear = false): string
    {
        return $this->pattern($date, $withYear ? 'd MMM y' : 'd MMM', $withYear ? 'j M Y' : 'j M');
    }

    /**
     * "Sat 12 Jul".
     */
    public function dayDate(string $date): string
    {
        return $this->pattern($date, 'EEE d MMM', 'D j M');
    }

    /**
     * "12 Jul – 20 Aug 2026", with the year once when both dates share it.
     */
    public function range(string $start, string $end): string
    {
        if ($start === $end) {
            return $this->date($start, true);
        }

        return substr($start, 0, 4) === substr($end, 0, 4)
            ? $this->date($start) . ' – ' . $this->date($end, true)
            : $this->date($start, true) . ' – ' . $this->date($end, true);
    }

    /**
     * "July 2026".
     */
    public function month(string $month): string
    {
        $label = $this->pattern($month . '-01', 'LLLL y', 'F Y');
        return mb_strtoupper(mb_substr($label, 0, 1)) . mb_substr($label, 1);
    }

    /**
     * "Jul".
     */
    public function monthShort(string $date): string
    {
        $label = $this->pattern($date, 'LLL', 'M');
        return mb_strtoupper(mb_substr($label, 0, 1)) . mb_substr($label, 1);
    }

    /**
     * Short weekday names by ISO number (1 = Monday).
     *
     * @return array<int,string>
     */
    public function weekdays(string $pattern = 'EEE'): array
    {
        $names = [];
        // 2024-01-01 is a Monday.
        for ($day = 1; $day <= 7; $day++) {
            $names[$day] = rtrim($this->pattern(sprintf('2024-01-%02d', $day), $pattern, 'D'), '.');
        }

        return $names;
    }

    /**
     * Amount stored as a decimal string, without decimals when round.
     */
    public function amount($amount): string
    {
        $value = $this->number($amount);
        return $value === '' ? '' : $this->withCurrency($value);
    }

    /**
     * Amount without the currency sign, for compact cells.
     */
    public function number($amount): string
    {
        if ($amount === null || $amount === '') {
            return '';
        }
        $cents = (int) round((float) $amount * 100);
        $decimals = $cents % 100 === 0 ? 0 : 2;
        if (class_exists(\NumberFormatter::class)) {
            $formatter = new \NumberFormatter($this->locale, \NumberFormatter::DECIMAL);
            $formatter->setAttribute(\NumberFormatter::MIN_FRACTION_DIGITS, $decimals);
            $formatter->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, $decimals);
            $value = $formatter->format($cents / 100);
            if (is_string($value)) {
                return $value;
            }
        }

        return number_format($cents / 100, $decimals, '.', ' ');
    }

    /**
     * Amount as typed in a field: no grouping, decimal separator of the
     * language.
     */
    public function input($amount): string
    {
        if ($amount === null || $amount === '') {
            return '';
        }
        $cents = (int) round((float) $amount * 100);
        $separator = '.';
        if (class_exists(\NumberFormatter::class)) {
            $symbol = (new \NumberFormatter($this->locale, \NumberFormatter::DECIMAL))->getSymbol(\NumberFormatter::DECIMAL_SEPARATOR_SYMBOL);
            $separator = is_string($symbol) && $symbol !== '' ? $symbol : '.';
        }

        return number_format($cents / 100, $cents % 100 === 0 ? 0 : 2, $separator, '');
    }

    public function cents(?int $cents): string
    {
        return $cents === null ? '' : $this->amount($cents / 100);
    }

    public function currencySign(): string
    {
        return defined('PMS_CURRENCY_SIGN') ? (string) PMS_CURRENCY_SIGN : '€';
    }

    public function currencyAfter(): bool
    {
        return defined('PMS_CURRENCY_POS') && PMS_CURRENCY_POS === 'after';
    }

    private function withCurrency(string $value): string
    {
        return $this->currencyAfter() ? $value . "\u{a0}" . $this->currencySign() : $this->currencySign() . $value;
    }

    private function pattern(string $date, string $icuPattern, string $phpFormat): string
    {
        $timestamp = gmmktime(12, 0, 0, (int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
        if (!class_exists(\IntlDateFormatter::class)) {
            return gmdate($phpFormat, $timestamp);
        }
        if (!isset($this->formatters[$icuPattern])) {
            $this->formatters[$icuPattern] = new \IntlDateFormatter($this->locale, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'UTC', null, $icuPattern);
        }
        $value = $this->formatters[$icuPattern]->format($timestamp);

        return is_string($value) ? $value : gmdate($phpFormat, $timestamp);
    }
}
