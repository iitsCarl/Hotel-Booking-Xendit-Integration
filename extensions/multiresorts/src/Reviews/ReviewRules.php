<?php

namespace DevCarl\Extensions\Multiresorts\Reviews;

use DevCarl\Extensions\Multiresorts\Booking\BookingStatus;
use DevCarl\Extensions\Multiresorts\Pricing\Stay;

/**
 * Reviews of the hotels, left by their guests after a stay booked on the
 * site, as the platforms do:
 *
 * - a confirmed booking with rooms, not imported from a platform, may be
 *   reviewed from its departure day and for WINDOW_DAYS days, once: the
 *   guest edits or deletes the review from the page of the booking;
 * - every review is read before it is published (moderation of the site,
 *   never of the hotel), and refused only for one of REASONS, which the
 *   guest is told: a review is never refused because it is negative;
 * - the hotel answers under the review.
 *
 * Pure: the booking comes from BookingRepository, today from Stay::today().
 */
final class ReviewRules
{
    public const PENDING = 'pending';
    public const PUBLISHED = 'published';
    public const REFUSED = 'refused';
    public const STATUSES = [self::PENDING, self::PUBLISHED, self::REFUSED];

    /** Why a review is refused, told to its author (MR_REVIEW_REASON_*). */
    public const REASONS = ['abusive', 'personal_data', 'off_topic', 'advertising', 'conflict'];
    /** Who the guest travelled with (MR_REVIEW_TRIP_*), optional. */
    public const TRIPS = ['couple', 'family', 'friends', 'solo', 'business'];

    /** Days after the departure during which the stay may be reviewed. */
    public const WINDOW_DAYS = 90;
    /** The invitation goes to the stays that ended in the last days only, never to old stays (first install, import). */
    public const INVITE_DAYS = 3;
    /** Hours of the site when invitations are sent, not in the night. */
    public const INVITE_FROM_HOUR = 10;
    public const INVITE_TO_HOUR = 20;

    public const TITLE_LENGTH = 100;
    public const TEXT_LENGTH = 2000;
    public const NAME_LENGTH = 40;

    public const ALLOWED = 'allowed';
    public const OFF = 'off';
    public const NOT_CONFIRMED = 'not_confirmed';
    public const PLATFORM = 'platform';
    public const ACTIVITIES = 'activities';
    public const NOT_YET = 'not_yet';
    public const EXPIRED = 'expired';

    /**
     * The setting of the hotel, "1" or "0", else that of the site.
     *
     * @param mixed $own Value of the column reviews of the hotel.
     */
    public static function allowedBy($own, bool $site): bool
    {
        $own = is_scalar($own) ? trim((string) $own) : '';

        return $own === '' ? $site : $own === '1';
    }

    /**
     * Whether the guest of a booking may write (or change) a review of it today.
     *
     * @param array<string,mixed> $booking Row of pm_booking with its rooms (BookingRepository).
     * @return array{possible:bool,reason:string,from:string,until:string} from and until: first and last days (Y-m-d).
     */
    public static function evaluate(array $booking, bool $allowed, string $today): array
    {
        $from = gmdate('Y-m-d', (int) $booking['departure']);
        $until = Stay::addDays($from, self::WINDOW_DAYS);
        $result = static function (bool $possible, string $reason) use ($from, $until): array {
            return ['possible' => $possible, 'reason' => $reason, 'from' => $from, 'until' => $until];
        };
        if (!$allowed) {
            return $result(false, self::OFF);
        }
        if ((string) $booking['status'] !== BookingStatus::CONFIRMED) {
            return $result(false, self::NOT_CONFIRMED);
        }
        if (($booking['id_calendar'] ?? null) !== null) {
            return $result(false, self::PLATFORM);
        }
        if (!is_array($booking['rooms'] ?? null) || $booking['rooms'] === []) {
            return $result(false, self::ACTIVITIES);
        }
        if ($today < $from) {
            return $result(false, self::NOT_YET);
        }
        if ($today > $until) {
            return $result(false, self::EXPIRED);
        }

        return $result(true, self::ALLOWED);
    }

    /**
     * Values of the review form, cleaned, and the fields in error.
     *
     * @param array<string,mixed> $post
     * @return array{values:array{rating:int,title:string,text:string,name:string,trip:string},errors:string[]}
     */
    public static function validate(array $post): array
    {
        $line = static function ($value, int $length): string {
            $value = is_string($value) ? trim(preg_replace('/\s+/u', ' ', strip_tags($value)) ?? '') : '';

            return mb_substr($value, 0, $length);
        };
        $text = is_string($post['text'] ?? null) ? strip_tags($post['text']) : '';
        // Paragraphs are kept, not the spaces around them nor more than one empty line.
        $text = trim(preg_replace(["/[ \t]+/u", "/ *\r?\n */u", "/\n{3,}/u"], [' ', "\n", "\n\n"], $text) ?? '');
        $rating = is_scalar($post['rating'] ?? null) && ctype_digit((string) $post['rating']) ? (int) $post['rating'] : 0;
        $trip = is_string($post['trip'] ?? null) && in_array($post['trip'], self::TRIPS, true) ? $post['trip'] : '';
        $values = [
            'rating' => $rating,
            'title' => $line($post['title'] ?? '', self::TITLE_LENGTH),
            'text' => mb_substr($text, 0, self::TEXT_LENGTH),
            'name' => $line($post['name'] ?? '', self::NAME_LENGTH),
            'trip' => $trip
        ];
        $errors = [];
        if ($rating < 1 || $rating > 5) {
            $errors[] = 'rating';
        }
        if (mb_strlen($values['name']) < 2) {
            $errors[] = 'name';
        }

        return ['values' => $values, 'errors' => $errors];
    }

    /**
     * Name shown under a review: the first name and the initial of the last name.
     */
    public static function displayName(string $firstname, string $lastname): string
    {
        $firstname = trim(preg_replace('/\s+/u', ' ', $firstname) ?? '');
        $lastname = trim($lastname);
        $initial = $lastname !== '' ? mb_strtoupper(mb_substr($lastname, 0, 1)) . '.' : '';
        if ($firstname === '') {
            return $initial;
        }
        $firstname = mb_convert_case(mb_strtolower($firstname), MB_CASE_TITLE);

        return mb_substr(trim($firstname . ' ' . $initial), 0, self::NAME_LENGTH);
    }

    /**
     * Number of reviews, average (one decimal) and number of reviews of each rating, from 5 to 1.
     *
     * @param int[] $ratings
     * @return array{count:int,average:float,distribution:array<int,int>}
     */
    public static function summary(array $ratings): array
    {
        $distribution = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
        foreach ($ratings as $rating) {
            $rating = (int) $rating;
            if (isset($distribution[$rating])) {
                $distribution[$rating]++;
            }
        }
        $count = array_sum($distribution);
        $total = 0;
        foreach ($distribution as $rating => $number) {
            $total += $rating * $number;
        }

        return ['count' => $count, 'average' => $count > 0 ? round($total / $count, 1) : 0.0, 'distribution' => $distribution];
    }

    /**
     * Word for an average, as the platforms show it: key of a text, empty below 3.5.
     */
    public static function label(float $average): string
    {
        if ($average >= 4.5) {
            return 'MR_RATING_EXCELLENT';
        }
        if ($average >= 4.0) {
            return 'MR_RATING_VERY_GOOD';
        }

        return $average >= 3.5 ? 'MR_RATING_GOOD' : '';
    }

    /**
     * Days of departure of the stays whose guests are invited today: the
     * last INVITE_DAYS days, today excluded.
     *
     * @return array{0:string,1:string} First and last days (Y-m-d).
     */
    public static function inviteRange(string $today): array
    {
        return [Stay::addDays($today, -self::INVITE_DAYS), Stay::addDays($today, -1)];
    }

    public static function inviteHour(int $hour): bool
    {
        return $hour >= self::INVITE_FROM_HOUR && $hour < self::INVITE_TO_HOUR;
    }

    /**
     * Whether an address can receive an e-mail: never a domain reserved for
     * examples and tests (RFC 2606 and 6761), such as those of the demo bookings.
     */
    public static function deliverable(string $email): bool
    {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $domain = strtolower(substr($email, (int) strrpos($email, '@') + 1));

        return preg_match('/(^|\.)(example\.(com|net|org)|example|test|invalid|localhost)$/', $domain) !== 1;
    }
}
