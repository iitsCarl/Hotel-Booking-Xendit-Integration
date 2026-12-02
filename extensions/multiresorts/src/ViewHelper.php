<?php

namespace DevCarl\Extensions\Multiresorts;

use DevCarl\Common\Utils\FileUtils;
use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\StrUtils;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Core\Services\AssetsManager;
use DevCarl\Extensions\Multiresorts\Currency\ExchangeRateStore;
use DevCarl\Extensions\Multiresorts\Currency\ExchangeRates;
use DevCarl\Extensions\Multiresorts\Models\Facility;
use DevCarl\Extensions\Multiresorts\Pricing\Stay;
use DevCarl\Extensions\Multiresorts\Reviews\ReviewRules;
use DevCarl\Services\SiteContext;

/**
 * Small helpers shared by the front views. Every method returns escaped HTML
 * or a plain string meant to be escaped by the view, as documented.
 */
final class ViewHelper
{
    /** @var array{main:string,shown:string,rate:float,converted:bool}|null Currency of the prices of the request, once known. */
    private static $currency;
    /** @var bool Whether the page shows what the guest pays (see showCharged()). */
    private static $charged = false;

    /**
     * Front text from pm_text (Texts module), or the fallback. Not escaped.
     */
    public static function text(string $key, string $fallback): string
    {
        $value = SiteContext::get()->texts[$key] ?? '';
        return is_string($value) && $value !== '' ? $value : $fallback;
    }

    /**
     * Styles of the front pages, with the icons the extension ships: those of
     * the theme may not include them.
     */
    public static function addStyles(): void
    {
        AssetsManager::addCss(UrlUtils::extensionAsset('multiresorts', 'css/icons.css'));
        AssetsManager::addCss(UrlUtils::extensionAsset('multiresorts', 'css/multiresorts.css'));
    }

    /**
     * Styles and script of the pages without stay search (booking page).
     */
    public static function addScript(): void
    {
        self::addStyles();
        AssetsManager::addJs(UrlUtils::extensionAsset('multiresorts', 'js/multiresorts.js'));
    }

    /**
     * Styles and scripts of the stay search and the room choice: the date
     * range calendar (in the language of the page when translated) and the
     * script of the extension.
     */
    public static function addSearchAssets(): void
    {
        AssetsManager::addCss(UrlUtils::extensionAsset('multiresorts', 'vendor/flatpickr/flatpickr.min.css'));
        self::addStyles();
        AssetsManager::addJs(UrlUtils::extensionAsset('multiresorts', 'vendor/flatpickr/flatpickr.min.js'));
        $language = defined('PMS_LANG_TAG') ? strtolower(substr((string) PMS_LANG_TAG, 0, 2)) : 'en';
        if (is_file(dirname(__DIR__) . '/public/vendor/flatpickr/l10n/' . $language . '.js')) {
            AssetsManager::addJs(UrlUtils::extensionAsset('multiresorts', 'vendor/flatpickr/l10n/' . $language . '.js'));
        }
        AssetsManager::addJs(UrlUtils::extensionAsset('multiresorts', 'js/multiresorts.js'));
    }

    /**
     * Icons of facilities with their names as tooltips, as escaped HTML; the
     * facilities beyond $max are counted in a last item.
     *
     * @param Facility[] $facilities
     */
    public static function facilityIcons(array $facilities, int $max = 8): string
    {
        if ($facilities === []) {
            return '';
        }
        $html = '<ul class="mr-facility-icons nostyle">';
        foreach (array_slice($facilities, 0, $max) as $facility) {
            $name = HtmlUtils::escape($facility->name);
            $html .= '<li title="' . $name . '"><i class="fa-light fa-fw fa-' . HtmlUtils::classNames($facility->icon !== '' ? $facility->icon : 'check')
                . '" aria-hidden="true"></i><span class="visually-hidden">' . $name . '</span></li>';
        }
        if (count($facilities) > $max) {
            $html .= '<li class="mr-facility-icons__more">+' . (count($facilities) - $max) . '</li>';
        }

        return $html . '</ul>';
    }

    /**
     * Star rating as escaped HTML.
     */
    public static function stars(int $stars): string
    {
        $stars = max(0, min(5, $stars));
        if ($stars === 0) {
            return '';
        }

        $label = sprintf(self::text('MR_STARS', '%d-star hotel'), $stars);
        return '<span class="mr-stars" title="' . HtmlUtils::escape($label) . '">'
            . str_repeat('<i class="fa-solid fa-star" aria-hidden="true"></i>', $stars)
            . '<span class="visually-hidden">' . HtmlUtils::escape($label) . '</span></span>';
    }

    /**
     * Average of reviews with one decimal in the language of the site, such
     * as "4.6" or "4,6". Not escaped.
     */
    public static function average(float $average): string
    {
        if (class_exists(\NumberFormatter::class)) {
            $formatter = new \NumberFormatter(defined('PMS_LOCALE') ? (string) PMS_LOCALE : 'en_GB', \NumberFormatter::DECIMAL);
            $formatter->setAttribute(\NumberFormatter::MIN_FRACTION_DIGITS, 1);
            $formatter->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, 1);
            $value = $formatter->format($average);
            if (is_string($value)) {
                return $value;
            }
        }

        return number_format($average, 1, '.', '');
    }

    /**
     * Rating of a hotel, as the platforms show it: a gold star (a rating,
     * unlike the stars of the category), the average out of 5, its word and
     * the number of reviews; a link to the reviews when one is given.
     * Escaped HTML, empty without published reviews.
     *
     * @param array{count:int,average:float}|null $rating See ReviewRules::summary().
     */
    public static function rating(?array $rating, string $link = ''): string
    {
        $count = (int) ($rating['count'] ?? 0);
        if ($count <= 0) {
            return '';
        }
        $average = self::average((float) $rating['average']);
        $reviews = sprintf($count > 1 ? self::text('MR_REVIEWS_COUNT', '%d reviews') : self::text('MR_REVIEWS_COUNT_ONE', '%d review'), $count);
        $word = ReviewRules::label((float) $rating['average']);
        $label = sprintf(self::text('MR_RATING_OUT_OF', '%s out of 5'), $average) . ($word !== '' ? ', ' . self::text($word, '') : '') . ', ' . $reviews;
        $content = '<i class="fa-solid fa-star" aria-hidden="true"></i>'
            . '<span aria-hidden="true"><strong>' . HtmlUtils::escape($average) . '</strong>'
            . ($word !== '' ? ' <span class="mr-rating__word">' . HtmlUtils::escape(self::text($word, '')) . '</span>' : '')
            . ' <span class="mr-rating__count">(' . HtmlUtils::escape($reviews) . ')</span></span>'
            . '<span class="visually-hidden">' . HtmlUtils::escape($label) . '</span>';

        return $link !== ''
            ? '<a class="mr-rating" href="' . HtmlUtils::url($link) . '">' . $content . '</a>'
            : '<span class="mr-rating">' . $content . '</span>';
    }

    /**
     * Stars of a review, filled up to its rating. Escaped HTML.
     */
    public static function reviewStars(int $rating): string
    {
        $rating = max(0, min(5, $rating));
        $label = sprintf(self::text('MR_REVIEW_STARS', '%d out of 5'), $rating);

        return '<span class="mr-review-stars" title="' . HtmlUtils::escape($label) . '">'
            . str_repeat('<i class="fa-solid fa-star" aria-hidden="true"></i>', $rating)
            . str_repeat('<i class="fa-solid fa-star is-empty" aria-hidden="true"></i>', 5 - $rating)
            . '<span class="visually-hidden">' . HtmlUtils::escape($label) . '</span></span>';
    }

    /**
     * Price of the site (main currency) in the currency shown, as escaped HTML.
     */
    public static function price(float $price): string
    {
        return self::cents((int) round($price * 100));
    }

    /**
     * Amount in cents of the site (main currency) in the currency shown, as
     * escaped HTML: converted into the currency chosen by the visitor when
     * the site has its rate, never on the pages of what the guest pays.
     */
    public static function cents(int $cents): string
    {
        $currency = self::currency();
        if (self::$charged || !$currency['converted']) {
            return HtmlUtils::escape(self::money($cents, $currency['main']));
        }

        return HtmlUtils::escape(self::money(ExchangeRates::convert($cents, $currency['rate']), $currency['shown']));
    }

    /**
     * The pages of a booking and of its payment show what the guest pays:
     * the amounts stay in the main currency of the site.
     */
    public static function showCharged(bool $charged = true): void
    {
        self::$charged = $charged;
    }

    /**
     * Currency of the prices shown: the one chosen by the visitor when the
     * site has its rate (ExchangeRates), else the main currency.
     *
     * @return array{main:string,shown:string,rate:float,converted:bool}
     */
    public static function currency(): array
    {
        if (self::$currency === null) {
            $main = defined('PMS_DEFAULT_CURRENCY_CODE') ? strtoupper((string) PMS_DEFAULT_CURRENCY_CODE) : '';
            $shown = defined('PMS_CURRENCY_CODE') ? strtoupper((string) PMS_CURRENCY_CODE) : $main;
            $rate = null;
            if ($main !== '' && $shown !== $main) {
                try {
                    $rate = (new ExchangeRateStore(SiteContext::get()->getDb()))->rate($main, $shown, Stay::today());
                } catch (\Throwable $exception) {
                    $rate = null;
                }
            }
            self::$currency = ['main' => $main, 'shown' => $rate !== null ? $shown : $main, 'rate' => $rate ?? 1.0, 'converted' => $rate !== null];
        }

        return self::$currency;
    }

    /**
     * What the visitor is told of the currency of the prices, empty when
     * they are in the main currency: indicative in the currency chosen, or,
     * on the pages of what the guest pays, the currency charged and the
     * total in the currency chosen. Not escaped.
     *
     * @param int|null $total Total in cents of the page of what the guest pays.
     */
    public static function currencyNote(?int $total = null): string
    {
        $currency = self::currency();
        if (!$currency['converted']) {
            return '';
        }
        if (self::$charged && $total !== null) {
            return sprintf(self::text('MR_CURRENCY_CHARGED', 'You pay in %1$s. About %2$s in %3$s, at an indicative rate.'),
                $currency['main'], self::money(ExchangeRates::convert($total, $currency['rate']), $currency['shown']), $currency['shown']);
        }

        return self::$charged
            ? sprintf(self::text('MR_CURRENCY_CHARGED_ONLY', 'Amounts in %s, the currency you pay in.'), $currency['main'])
            : sprintf(self::text('MR_CURRENCY_SHOWN', 'Prices in %1$s at an indicative rate: you pay in %2$s.'), $currency['shown'], $currency['main']);
    }

    /**
     * An amount in cents in a currency, with its sign. Not escaped.
     */
    private static function money(int $cents, string $code): string
    {
        if ($code === '') {
            return StrUtils::formatPrice($cents / 100);
        }
        $sign = $code === (defined('PMS_CURRENCY_CODE') ? strtoupper((string) PMS_CURRENCY_CODE) : '')
            ? (string) PMS_CURRENCY_SIGN
            : (defined('PMS_DEFAULT_CURRENCY_SIGN') ? (string) PMS_DEFAULT_CURRENCY_SIGN : $code);

        return StrUtils::formatPrice($cents / 100, $sign, $code);
    }

    /**
     * Date and time of an instant (timestamp) in the time zone of the site,
     * such as "2 October 2026 at 14:30". Not escaped.
     */
    public static function instant(int $timestamp): string
    {
        $timezone = defined('PMS_TIME_ZONE') ? (string) PMS_TIME_ZONE : date_default_timezone_get();
        if (class_exists(\IntlDateFormatter::class)) {
            $locale = defined('PMS_LOCALE') ? (string) PMS_LOCALE : 'en_GB';
            $value = (new \IntlDateFormatter($locale, \IntlDateFormatter::LONG, \IntlDateFormatter::SHORT, $timezone))->format($timestamp);
            if (is_string($value)) {
                return $value;
            }
        }

        return (new \DateTimeImmutable('@' . $timestamp))->setTimezone(new \DateTimeZone($timezone))->format('Y-m-d H:i');
    }

    /**
     * Calendar date (Y-m-d) in the language of the site, such as "Sat 12 Jul
     * 2026". Not escaped.
     */
    public static function date(string $date, string $pattern = 'EEE d MMM y'): string
    {
        $timestamp = gmmktime(12, 0, 0, (int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
        if (class_exists(\IntlDateFormatter::class)) {
            $locale = defined('PMS_LOCALE') ? (string) PMS_LOCALE : 'en_GB';
            $formatter = new \IntlDateFormatter($locale, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'UTC', null, $pattern);
            $value = $formatter->format($timestamp);
            if (is_string($value)) {
                return $value;
            }
        }

        return gmdate('D j M Y', $timestamp);
    }

    /**
     * Plain text excerpt of a text that may contain HTML. Not escaped.
     */
    public static function excerpt(string $text, int $length = 160): string
    {
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        if (mb_strlen($text, 'UTF-8') <= $length) {
            return $text;
        }

        return rtrim(mb_substr($text, 0, $length - 1, 'UTF-8')) . '…';
    }

    /**
     * Public URL of an image of a module (hotel, room, destination), or an
     * empty string when the file is missing. Not escaped.
     *
     * @param array{id:int,file:string} $image Row of the module file table.
     */
    public static function imageUrl(string $module, array $image, string $size = 'medium'): string
    {
        $size = in_array($size, ['big', 'medium', 'small'], true) ? $size : 'medium';
        if (!preg_match('/^[a-z][a-z0-9_]*$/', $module) || (int) ($image['id'] ?? 0) <= 0) {
            return '';
        }

        $path = FileUtils::preferredImagePath(
            SYSBASE . 'public/medias/' . $module . '/' . $size . '/' . (int) $image['id'] . '/' . basename((string) ($image['file'] ?? ''))
        );

        return is_file($path) ? (string) FileUtils::publicFileUrl($path) : '';
    }

    /**
     * Whether one of the activities of a page may be booked alone.
     *
     * @param array<int,\DevCarl\Extensions\Multiresorts\Models\HotelActivity> $activities
     */
    public static function anyStandalone(array $activities): bool
    {
        foreach ($activities as $item) {
            if (isset($item->activity) && $item->activity->standalone) {
                return true;
            }
        }

        return false;
    }

    /**
     * Duration of an activity: "90 min", "1,5 h", "2 day(s)". Not escaped.
     */
    public static function duration(int $minutes): string
    {
        if ($minutes <= 0) {
            return '';
        }
        if ($minutes % 1440 === 0) {
            return sprintf(self::text('MR_DURATION_DAYS', '%d day(s)'), intdiv($minutes, 1440));
        }
        if ($minutes >= 60) {
            return sprintf(self::text('MR_DURATION_HOURS', '%s h'), rtrim(rtrim(number_format($minutes / 60, 1, ',', ''), '0'), ','));
        }

        return sprintf(self::text('MR_DURATION_MINUTES', '%d min'), $minutes);
    }

    /**
     * External website URL when it is an absolute http(s) address, or an
     * empty string. Not escaped.
     */
    public static function website(string $url): string
    {
        $url = trim($url);
        if ($url !== '' && !preg_match('~^https?://~i', $url)) {
            $url = 'https://' . $url;
        }

        return filter_var($url, FILTER_VALIDATE_URL) && preg_match('~^https?://~i', $url) ? $url : '';
    }

    /**
     * Attributes of a form checked by reCAPTCHA (public/js/multiresorts.js
     * gets the token), empty when the forms are not checked.
     */
    public static function recaptchaAttributes(string $siteKey, string $action): string
    {
        if ($siteKey === '') {
            return '';
        }

        return ' data-mr-recaptcha="' . HtmlUtils::escape($action) . '" data-mr-recaptcha-key="' . HtmlUtils::escape($siteKey) . '"';
    }

    /**
     * Hidden field of the token and the notice Google asks for when its
     * badge is not shown, empty when the forms are not checked.
     */
    public static function recaptchaFields(string $siteKey): string
    {
        if ($siteKey === '') {
            return '';
        }
        $notice = sprintf(
            HtmlUtils::escape(self::text('MR_RECAPTCHA_NOTICE', 'This form is protected by reCAPTCHA: the %1$s and the %2$s of Google apply.')),
            '<a href="https://policies.google.com/privacy" target="_blank" rel="noopener noreferrer">' . HtmlUtils::escape(self::text('MR_RECAPTCHA_PRIVACY', 'privacy policy')) . '</a>',
            '<a href="https://policies.google.com/terms" target="_blank" rel="noopener noreferrer">' . HtmlUtils::escape(self::text('MR_RECAPTCHA_TERMS', 'terms of service')) . '</a>'
        );

        return '<input type="hidden" name="' . \DevCarl\Extensions\Multiresorts\Booking\BookingRecaptcha::FIELD . '" value="">'
            . '<p class="mr-recaptcha-notice">' . $notice . '</p>';
    }
}
