<?php

namespace DevCarl\Extensions\Multiresorts\Pricing;

/**
 * Free cancellation of the standard rate, the offer at the room prices that
 * every hotel sells: a setting of the site that each hotel may replace. An
 * offer (rate plan) keeps its own terms.
 *
 * "none": no free cancellation promised, the terms of the hotel apply;
 * a number: free cancellation until that many days before arrival (0: up to
 * the day of arrival). An empty value of the hotel follows the site.
 */
final class StandardTerms
{
    public const NONE = 'none';

    /** Days offered in the settings. */
    public const DAYS = [0, 1, 2, 3, 5, 7, 10, 14, 21, 30];

    /**
     * Days of free cancellation of the standard rate, null when none is promised.
     *
     * @param mixed $hotel Value of the hotel (column standard_cancellation), empty to follow the site.
     * @param mixed $site Value of the site setting.
     */
    public static function days($hotel, $site): ?int
    {
        $hotel = is_scalar($hotel) ? trim((string) $hotel) : '';
        $value = $hotel !== '' ? $hotel : (is_scalar($site) ? trim((string) $site) : '');

        return preg_match('/^\d{1,3}$/', $value) && (int) $value <= 365 ? (int) $value : null;
    }

    /**
     * Options of the settings: "none", then the days.
     *
     * @param callable(int):string $label Label of a number of days.
     * @return array<string,string>
     */
    public static function options(string $none, callable $label): array
    {
        $options = [self::NONE => $none];
        foreach (self::DAYS as $days) {
            $options[(string) $days] = $label($days);
        }

        return $options;
    }
}
