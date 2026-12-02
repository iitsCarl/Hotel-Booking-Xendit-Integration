<?php

namespace DevCarl\Extensions\Multiresorts\Import\Legacy;

use DevCarl\Extensions\Multiresorts\IconCatalog;

/**
 * Values of the legacy Panda Multi Resorts and Panda Resort converted to
 * those of this extension, without any database access (docs/IMPORT_LEGACY.md).
 */
final class LegacyValues
{
    /** Quantity offered for the services the legacy sold by quantity, without a maximum. */
    public const SERVICE_MAX_QUANTITY = 10;

    /** Legacy facility images => icons of the facilities (IconCatalog). */
    private const FACILITY_ICONS = [
        'adsl' => 'wifi', 'air-conditioning' => 'snowflake', 'baby-cot' => 'baby', 'balcony' => 'door-open', 'barbecue' => 'campfire',
        'bath' => 'bath', 'cloakroom' => 'clothes-hanger', 'coffee' => 'mug-hot', 'cooktop' => 'fire-burner', 'desk' => 'laptop',
        'dishwasher' => 'kitchen-set', 'dvd' => 'compact-disc', 'elevator' => 'elevator', 'fan' => 'fan', 'free-parking' => 'square-parking',
        'fridge' => 'refrigerator', 'hairdryer' => 'hair-dryer', 'hifi' => 'speaker', 'iron' => 'shirt', 'lounge' => 'couch',
        'microwaves' => 'microwave', 'mini-bar' => 'martini-glass', 'non-smoking' => 'ban-smoking', 'paid-parking' => 'square-parking',
        'pet-allowed' => 'paw', 'pet-not-allowed' => 'ban', 'phone' => 'phone', 'radio' => 'radio', 'restaurant' => 'utensils', 'room-service' => 'bell-concierge',
        'safe' => 'vault', 'satellite' => 'satellite-dish', 'shower' => 'shower', 'terrasse' => 'sun', 'terrace' => 'sun', 'tv' => 'tv',
        'washing-machine' => 'washing-machine', 'wheelchair' => 'wheelchair', 'wifi' => 'wifi', 'pool' => 'water-ladder',
        'swimming-pool' => 'water-ladder', 'spa' => 'spa', 'gym' => 'dumbbell', 'fitness' => 'dumbbell', 'breakfast' => 'croissant',
        'bar' => 'martini-glass', 'kitchen' => 'kitchen-set', 'garden' => 'tree', 'beach' => 'umbrella-beach', 'parking' => 'square-parking',
        'shuttle' => 'plane-departure', 'laundry' => 'washing-machine', 'heating' => 'fireplace', 'jacuzzi' => 'hot-tub-person'
    ];

    /**
     * How a legacy service is charged: per stay or per night, for the booking,
     * each person, adult or child, and whether the guest chooses a quantity.
     *
     * @return array{basis:string,target:string,max_quantity:int,known:bool}
     */
    public static function service(string $type): array
    {
        $type = strtolower(trim($type));
        $quantity = strpos($type, 'qty') === 0;
        $rest = $quantity ? ltrim(substr($type, 3), '-') : $type;
        $map = [
            '' => ['stay', 'booking'], 'package' => ['stay', 'booking'], 'night' => ['night', 'booking'],
            'person' => ['stay', 'person'], 'person-night' => ['night', 'person'],
            'adult' => ['stay', 'adult'], 'adult-night' => ['night', 'adult'],
            'child' => ['stay', 'child'], 'child-night' => ['night', 'child']
        ];
        $known = isset($map[$rest]) && ($type !== '' || $quantity);
        [$basis, $target] = $map[$rest] ?? ['stay', 'booking'];

        return ['basis' => $basis, 'target' => $target, 'max_quantity' => $quantity ? self::SERVICE_MAX_QUANTITY : 1, 'known' => $known];
    }

    /**
     * Status of a legacy booking: 1 pending, 2 cancelled, 3 payment refused, 4 confirmed.
     *
     * @return array{status:string,note:?string}
     */
    public static function bookingStatus($status): array
    {
        switch ((int) $status) {
            case 2:
                return ['status' => 'cancelled', 'note' => null];
            case 3:
                return ['status' => 'cancelled', 'note' => 'payment_refused'];
            case 4:
                return ['status' => 'confirmed', 'note' => null];
            default:
                return ['status' => 'pending', 'note' => null];
        }
    }

    /**
     * Payment method of a legacy booking: those this extension still offers
     * keep their key, the others (card processors of the legacy) are kept as
     * they were, for the history.
     */
    public static function paymentMethod(?string $option): string
    {
        $option = strtolower(trim((string) $option));
        // The labels before 7.0.0 ("On arrival", "Credit card (2Checkout.com)"), then the keys.
        $map = ['arrival' => 'hotel', 'on arrival' => 'hotel', 'hotel' => 'hotel', 'check' => 'check', 'cheque' => 'check', 'transfer' => 'transfer',
            'paypal' => 'paypal', 'stripe' => 'stripe', 'credit card (2checkout.com)' => 'card'];
        if (isset($map[$option])) {
            return $map[$option];
        }

        return $option === '' ? 'hotel' : substr(preg_replace('/[^a-z0-9_]+/', '_', $option), 0, 20);
    }

    /**
     * Payment settings of the old site (PAYMENT_TYPE, ENABLE_DOWN_PAYMENT,
     * DOWN_PAYMENT_RATE, DOWN_PAYMENT_AMOUNT) as those of the extension. The
     * old site asked for its down payment from a total (DOWN_PAYMENT_AMOUNT)
     * and below it for the whole stay: the threshold of this version. Its
     * card processors (2Checkout, Braintree, Razorpay) are gone.
     *
     * @return array{methods:string[],dropped:string[],prepayment:string,prepayment_rate:int,prepayment_threshold:float}
     */
    public static function paymentSettings(string $types, bool $downPayment, float $rate, float $amount): array
    {
        $known = ['arrival' => 'arrival', 'check' => 'check', 'paypal' => 'paypal', 'transfer' => 'transfer', 'stripe' => 'stripe', 'xendit' => 'xendit'];
        $methods = [];
        $dropped = [];
        foreach (explode(',', strtolower($types)) as $type) {
            $type = trim($type);
            if ($type === '') {
                continue;
            }
            if (!isset($known[$type])) {
                $dropped[] = $type;
            } elseif (!in_array($known[$type], $methods, true)) {
                $methods[] = $known[$type];
            }
        }
        $percent = $downPayment && $rate > 0 && $rate < 100;

        return [
            'methods' => $methods !== [] ? $methods : ['arrival'],
            'dropped' => $dropped,
            'prepayment' => $percent ? 'percent' : 'full',
            'prepayment_rate' => $percent ? max(1, (int) round($rate)) : 30,
            'prepayment_threshold' => $percent ? max(0.0, round($amount, 2)) : 0.0
        ];
    }

    /**
     * Whether a setting of the old site can go as it is into config/config.php.
     */
    public static function validSetting(string $name, string $value): bool
    {
        switch ($name) {
            case 'TIME_ZONE':
                return in_array($value, \DateTimeZone::listIdentifiers(), true);
            case 'EMAIL':
            case 'SENDER_EMAIL':
                return filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
            case 'CURRENCY_POS':
                return in_array($value, ['before', 'after'], true);
            case 'SMTP_SECURITY':
                return in_array($value, ['', 'ssl', 'tls'], true);
            case 'SMTP_PORT':
                return ctype_digit($value) && (int) $value > 0 && (int) $value < 65536;
            case 'CURRENCY_ENABLED':
            case 'LANG_ENABLED':
            case 'ENABLE_COOKIES_NOTICE':
            case 'USE_SMTP':
            case 'SMTP_AUTH':
                return in_array($value, ['0', '1'], true);
            case 'ADMIN_LANG_FILE':
                return (bool) preg_match('/^[a-z]{2}(_[A-Z]{2})?\.ini$/', $value);
        }

        return strlen($value) <= 1000 && strpos($value, "\0") === false;
    }

    /**
     * Packages of the legacy before 4.4.0, which stored a type on each rate
     * (with its minimum stay and days of arrival and departure): those that
     * 4.4.0 created from these types.
     *
     * @return array<string,array{name:string,days:int[],min_nights:int,max_nights:int}>
     */
    public static function packagesBefore440(): array
    {
        return [
            'week-end' => ['name' => 'Week-end', 'days' => [5, 6, 7], 'min_nights' => 0, 'max_nights' => 0],
            'night' => ['name' => 'Night', 'days' => [1, 2, 3, 4, 5, 6, 7], 'min_nights' => 0, 'max_nights' => 0],
            'mid-week' => ['name' => 'Mid-week', 'days' => [1, 2, 3, 4, 5], 'min_nights' => 3, 'max_nights' => 4],
            '2-nights' => ['name' => '2 nights', 'days' => [1, 2, 3, 4], 'min_nights' => 2, 'max_nights' => 2],
            'week' => ['name' => 'Week', 'days' => [1, 2, 3, 4, 5, 6, 7], 'min_nights' => 7, 'max_nights' => 0]
        ];
    }

    /**
     * Icon of a facility from its legacy image (wheelchair.png => wheelchair),
     * or null when none fits.
     */
    public static function facilityIcon(string $file): ?string
    {
        $name = strtolower(pathinfo(basename($file), PATHINFO_FILENAME));
        $name = trim(preg_replace('/[^a-z0-9]+/', '-', $name), '-');
        if (isset(self::FACILITY_ICONS[$name])) {
            return self::FACILITY_ICONS[$name];
        }

        return $name !== '' && IconCatalog::isFacilityIcon($name) ? $name : null;
    }

    /**
     * Type of a legacy tax from its use: a tax included in the price of a rate
     * or a service (`id_tax`) is VAT; a tax added to it (`taxes`), a
     * percentage of the room amount.
     *
     * @return array{type:string,both:bool}
     */
    public static function taxType(bool $includedSomewhere, bool $addedSomewhere): array
    {
        return ['type' => $includedSomewhere || !$addedSomewhere ? 'vat' : 'percent', 'both' => $includedSomewhere && $addedSomewhere];
    }

    /**
     * Discount of a legacy coupon: `rate` is a percentage, `fixed` an amount.
     */
    public static function couponDiscount(?string $type): string
    {
        return strtolower(trim((string) $type)) === 'fixed' ? 'fixed' : 'percent';
    }

    /**
     * Date of a legacy timestamp (the legacy stores days at midnight GMT).
     */
    public static function date($timestamp): ?string
    {
        if ($timestamp === null || $timestamp === '' || !is_numeric($timestamp) || (int) $timestamp <= 0) {
            return null;
        }

        return gmdate('Y-m-d', (int) $timestamp);
    }

    /**
     * A rated legacy comment of a hotel as a review of this extension
     * (pm_hotel_review): published, as it was, but not verified, since no
     * booking of the site vouches for it. Null without a rating of 1 to 5.
     *
     * @param array<string,mixed> $comment Row of the legacy pm_comment.
     * @return array<string,mixed>|null
     */
    public static function hotelReview(array $comment, int $hotelId): ?array
    {
        $rating = is_numeric($comment['rating'] ?? null) ? (int) $comment['rating'] : 0;
        if ($rating < 1 || $rating > 5) {
            return null;
        }
        $plain = static function ($value): string {
            $value = preg_replace('/<br\s*\/?>/i', "\n", (string) $value) ?? '';

            return trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        };
        $date = is_numeric($comment['add_date'] ?? null) && (int) $comment['add_date'] > 0 ? (int) $comment['add_date'] : null;

        return [
            'id_hotel' => $hotelId,
            'rating' => $rating,
            'title' => mb_substr(preg_replace('/\s+/u', ' ', $plain($comment['title'] ?? '')) ?? '', 0, 100),
            'text' => mb_substr($plain($comment['msg'] ?? ''), 0, 5000),
            'name' => mb_substr(preg_replace('/\s+/u', ' ', $plain($comment['name'] ?? '')) ?? '', 0, 40),
            'status' => 'published',
            'verified' => 0,
            'add_date' => $date,
            'publish_date' => $date
        ];
    }

    /**
     * The property of a site of one hotel: Panda Resort 4 to 8 has no table of hotels. Its name, address, phone
     * and e-mail are those of the site, its coordinates those of the first place of its map, and its description
     * the home page of the old site in the language of the row.
     *
     * @param array<string,string> $settings Constants of common/config.php, without the PMS_ prefix.
     * @param array<string,mixed>|null $location First place of the map of the site (pm_location), null without.
     * @param array<string,mixed> $home Home page of the old site in one language (subtitle, descr, text).
     * @return array<string,mixed> A row of pm_hotel, without its id and language.
     */
    public static function property(array $settings, ?array $location, array $home): array
    {
        $setting = static function (string $name) use ($settings): string {
            return trim((string) ($settings[$name] ?? ''));
        };
        $title = $setting('OWNER') !== '' ? $setting('OWNER') : ($setting('SITE_TITLE') !== '' ? $setting('SITE_TITLE') : 'Hotel');
        $coordinate = static function (string $name) use ($location): ?float {
            return is_numeric($location[$name] ?? null) && (float) $location[$name] != 0 ? (float) $location[$name] : null;
        };

        return [
            'title' => mb_substr($title, 0, 250),
            'subtitle' => mb_substr(trim(strip_tags((string) ($home['subtitle'] ?? ''))), 0, 250),
            'alias' => self::alias($title),
            'descr' => trim((string) ($home['descr'] ?? '')),
            'text' => (string) ($home['text'] ?? ''),
            'address' => mb_substr($setting('ADDRESS') !== '' ? $setting('ADDRESS') : trim((string) ($location['address'] ?? '')), 0, 250),
            'lat' => $coordinate('lat'),
            'lng' => $coordinate('lng'),
            'email' => filter_var($setting('EMAIL'), FILTER_VALIDATE_EMAIL) !== false ? $setting('EMAIL') : '',
            'phone' => mb_substr($setting('PHONE') !== '' ? $setting('PHONE') : $setting('MOBILE'), 0, 50),
            'web' => '', 'class' => 0, 'facilities' => '', 'tags' => '', 'id_destination' => null, 'users' => '',
            'booking_mode' => 'instant', 'robots' => 'index,follow', 'home' => 1, 'checked' => 1, 'rank' => 1
        ];
    }

    /**
     * The contact details the demo gave the new site (demo/site.php, written when it had none) that the old site
     * does not replace: emptied, rather than showing the fictional numbers of the demo on a real site.
     *
     * @param array<string,string> $demo Constant => value the demo writes (PMS_OWNER, PMS_PHONE...).
     * @param array<string,string|null> $current Constant => value in the config file of this site, null when undefined.
     * @param array<string,string> $imported Constant => value the old site gives.
     * @return array<string,string> Constant => '' for each detail to empty.
     */
    public static function demoContactLeft(array $demo, array $current, array $imported): array
    {
        $left = [];
        foreach ($demo as $name => $value) {
            if (($current[$name] ?? null) === $value && !isset($imported[$name])) {
                $left[$name] = '';
            }
        }

        return $left;
    }

    /**
     * The alias of a name: lower case letters and digits, joined by dashes, the accents of the Latin letters removed.
     */
    public static function alias(string $name): string
    {
        $plain = strtr(mb_strtolower($name), [
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'æ' => 'ae', 'ç' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ñ' => 'n', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ø' => 'o', 'œ' => 'oe',
            'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ý' => 'y', 'ÿ' => 'y', 'ß' => 'ss', '&' => ' and '
        ]);
        $alias = trim((string) preg_replace('/[^a-z0-9]+/', '-', $plain), '-');

        return $alias !== '' ? substr($alias, 0, 100) : 'hotel';
    }

    /**
     * Ids of a legacy list ("1,4,2,,x" => [1, 4, 2]).
     *
     * @return int[]
     */
    public static function ids($list): array
    {
        $ids = [];
        foreach (explode(',', (string) $list) as $id) {
            $id = (int) trim($id);
            if ($id > 0 && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }
}
