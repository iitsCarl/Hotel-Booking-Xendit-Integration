<?php

namespace DevCarl\Extensions\Multiresorts\Import\Legacy;

use DevCarl\Extensions\Multiresorts\Pricing\Stay;

/**
 * Prices of one room of the legacy Panda Multi Resorts, converted to the
 * rates, offers, restrictions and supplements of this extension, without any
 * database access.
 *
 * The legacy prices a night with the first of its rates that covers it, the
 * packages with the longest minimum stay first, then the fewest people
 * included: a package gives the days of the week it sells, a minimum and a
 * maximum stay, and a day of arrival and of departure. Its periods end the
 * day before their end date.
 *
 * The conversion replays that choice night by night:
 * - the rates of the packages without condition (a minimum stay of at most
 *   one night, no maximum nor day) give the standard prices, grouped into
 *   periods with their prices by day of the week; a night none of them sells
 *   has no rate, as in the legacy;
 * - a night only a package with conditions sells takes its price, and its
 *   conditions become restrictions on arrival;
 * - elsewhere, a package with conditions becomes an offer of the room, adjusted
 *   by the difference with the standard price;
 * - the discount of a period becomes a promotion, its fixed supplement a
 *   mandatory supplement of the stay, its minimum stay a restriction.
 *
 * Every approximation is noted, for the report of the import.
 */
final class LegacyRates
{
    /**
     * @param array<int,array{name:string,days:int[],min_nights:int,max_nights:int,day_start:?int,day_end:?int}> $packages
     *        Packages of the legacy by id.
     * @param array<int,array{id:int,package:int,start:string,end:string,price:float,people:int,price_sup:float,child_price:float,children:array,discount:float,discount_type:string,fixed_sup:float,min_stay:?int}> $rates
     *        Periods of the room: dates Y-m-d as stored, amounts in the currency, children as [{min, max, price}].
     * @return array{rates:array,plans:array,restrictions:array,supplements:array,notes:array,capacity:array}
     *         Amounts in cents; dates Y-m-d, last one included.
     */
    public static function convert(array $packages, array $rates): array
    {
        $notes = [];
        $periods = [];
        foreach ($rates as $rate) {
            $package = $packages[(int) $rate['package']] ?? null;
            if ($package === null) {
                $notes[] = ['code' => 'rate_without_package', 'rate' => (int) $rate['id']];
                continue;
            }
            $start = (string) $rate['start'];
            $last = Stay::addDays((string) $rate['end'], -1);
            if (!Stay::isDate($start) || !Stay::isDate($last) || $last < $start) {
                $notes[] = ['code' => 'rate_without_night', 'rate' => (int) $rate['id']];
                continue;
            }
            $days = array_values(array_intersect(array_map('intval', (array) $package['days']), [1, 2, 3, 4, 5, 6, 7]));
            $periods[] = [
                'id' => (int) $rate['id'],
                'package' => (int) $rate['package'],
                'name' => trim((string) $package['name']),
                'days' => $days,
                'min_nights' => (int) $package['min_nights'],
                'max_nights' => (int) $package['max_nights'],
                'day_start' => (int) ($package['day_start'] ?? 0),
                'day_end' => (int) ($package['day_end'] ?? 0),
                'conditional' => self::isConditional($package),
                'start' => $start,
                'last' => $last,
                'price' => self::cents($rate['price']),
                'occupancy' => self::occupancy($rate),
                'discount' => (float) $rate['discount'],
                'discount_type' => (string) $rate['discount_type'] === 'fixed' ? 'fixed' : 'rate',
                'fixed_sup' => self::cents($rate['fixed_sup'] ?? 0),
                'min_stay' => isset($rate['min_stay']) && $rate['min_stay'] !== null ? (int) $rate['min_stay'] : null
            ];
        }
        if ($periods === []) {
            return ['rates' => [], 'plans' => [], 'restrictions' => [], 'supplements' => [], 'notes' => $notes, 'capacity' => ['max_adults' => null, 'max_people' => null]];
        }

        // The order in which the legacy tries its rates.
        usort($periods, static function (array $a, array $b) {
            return [$b['min_nights'], $a['occupancy']['people'], $a['id']] <=> [$a['min_nights'], $b['occupancy']['people'], $b['id']];
        });
        // Two periods tried at the same rank that share nights: the legacy took the first one
        // (the oldest), so the other one never applied on those nights. The client should check it.
        foreach ($periods as $i => $a) {
            foreach (array_slice($periods, $i + 1) as $b) {
                if ($a['min_nights'] === $b['min_nights'] && $a['occupancy']['people'] === $b['occupancy']['people']
                    && $a['start'] <= $b['last'] && $b['start'] <= $a['last'] && array_intersect($a['days'], $b['days']) !== []) {
                    $notes[] = ['code' => 'overlapping_periods', 'rate' => $a['id'], 'hidden' => $b['id']];
                }
            }
        }

        $first = min(array_column($periods, 'start'));
        $end = max(array_column($periods, 'last'));
        $nights = [];
        for ($night = $first; $night <= $end; $night = Stay::addDays($night, 1)) {
            $weekday = Stay::weekday($night);
            $standard = null;
            $fallback = null;
            foreach ($periods as $period) {
                if ($night < $period['start'] || $night > $period['last'] || !in_array($weekday, $period['days'], true)) {
                    continue;
                }
                if (!$period['conditional']) {
                    $standard = $standard ?? $period;
                } else {
                    $fallback = $fallback ?? $period;
                }
            }
            if ($standard !== null || $fallback !== null) {
                $nights[$night] = ['period' => $standard ?? $fallback, 'standard' => $standard !== null];
            }
        }

        $result = [
            'rates' => self::ratePeriods($nights),
            'plans' => [],
            'restrictions' => self::fallbackRestrictions($nights, $notes),
            'supplements' => [],
            'notes' => $notes
        ];

        $fallbacks = [];
        $used = [];
        foreach ($nights as $chosen) {
            $used[$chosen['period']['id']] = true;
            if (!$chosen['standard']) {
                $fallbacks[$chosen['period']['id']] = true;
            }
        }
        foreach ($periods as $period) {
            if (!$period['conditional'] && !isset($used[$period['id']])) {
                // Another period priced all its nights before it: the legacy never charged its price.
                $result['notes'][] = ['code' => 'period_never_applied', 'rate' => $period['id'], 'package' => $period['name']];
            }
        }
        foreach ($periods as $period) {
            if ($period['conditional']) {
                $plan = self::plan($period, $nights, $result['notes']);
                if ($plan !== null) {
                    $result['plans'][] = $plan;
                }
                if ($period['discount'] > 0 && isset($fallbacks[$period['id']])) {
                    $result['plans'][] = self::promotion($period, $nights, $result['notes']);
                }
            } elseif ($period['discount'] > 0) {
                $result['plans'][] = self::promotion($period, $nights, $result['notes']);
            }
            if ($period['fixed_sup'] > 0) {
                $result['supplements'][] = ['start' => $period['start'], 'end' => $period['last'], 'amount' => $period['fixed_sup'], 'rate' => $period['id']];
            }
            if ($period['min_stay'] !== null && $period['min_stay'] > 1) {
                $result['restrictions'][] = ['start' => $period['start'], 'end' => $period['last'], 'min_stay' => $period['min_stay'], 'max_stay' => null, 'closed_arrival' => null, 'closed_departure' => null];
                $result['notes'][] = ['code' => 'rate_min_stay', 'rate' => $period['id'], 'nights' => $period['min_stay']];
            }
        }
        if (count($result['supplements']) > 1) {
            $result['notes'][] = ['code' => 'supplements_added', 'count' => count($result['supplements'])];
        }
        $result['capacity'] = self::capacity($periods, $result['notes']);

        return $result;
    }

    /**
     * Guests the legacy sold at most: it refused every guest beyond those
     * included whose supplement was zero, so a period without an adult
     * supplement took no adult more, and without any supplement no guest more.
     * A free age bracket, refused too, is now sold free (the hotel meant it).
     *
     * @return array{max_adults:?int,max_people:?int} Null for no limit.
     */
    private static function capacity(array $periods, array &$notes): array
    {
        $adults = 0;
        $people = 0;
        foreach ($periods as $period) {
            $occupancy = $period['occupancy'];
            $childSupplement = $occupancy['extra_child'] ?? $occupancy['extra_adult'];
            $paidBracket = false;
            foreach ((array) $occupancy['children'] as $bracket) {
                if ($bracket['price'] > 0) {
                    $paidBracket = true;
                } else {
                    $notes[] = ['code' => 'free_children_sold', 'rate' => $period['id'], 'min' => $bracket['min'], 'max' => $bracket['max']];
                }
            }
            $adults = $adults === null || $occupancy['extra_adult'] > 0 ? null : max($adults, $occupancy['people']);
            $people = $people === null || $occupancy['extra_adult'] > 0 || $childSupplement > 0 || $paidBracket ? null : max($people, $occupancy['people']);
        }

        return ['max_adults' => $adults, 'max_people' => $people];
    }

    /**
     * Whether the legacy applies a package only to some stays.
     */
    public static function isConditional(array $package): bool
    {
        return (int) $package['min_nights'] > 1
            || (int) $package['max_nights'] > 0
            || !empty($package['day_start'])
            || !empty($package['day_end']);
    }

    /**
     * Amount of the legacy (a float in the currency) in cents.
     */
    public static function cents($amount): int
    {
        return (int) round((float) $amount * 100);
    }

    /**
     * Occupancy of a legacy rate: the price covers `people` persons, each
     * adult more pays `price_sup`, each child more its age bracket, otherwise
     * `child_price`, otherwise `price_sup` (a null supplement inherits it).
     *
     * @return array{people:int,extra_adult:int,extra_child:?int,children:?array}
     */
    private static function occupancy(array $rate): array
    {
        $children = [];
        foreach ((array) ($rate['children'] ?? []) as $bracket) {
            $children[] = ['min' => (int) $bracket['min'], 'max' => (int) $bracket['max'], 'price' => self::cents($bracket['price'])];
        }
        usort($children, static function (array $a, array $b) {
            return $a['min'] <=> $b['min'];
        });
        $childPrice = self::cents($rate['child_price'] ?? 0);

        return [
            'people' => max(0, (int) $rate['people']),
            'extra_adult' => max(0, self::cents($rate['price_sup'] ?? 0)),
            'extra_child' => $childPrice > 0 ? $childPrice : null,
            'children' => $children !== [] ? $children : null
        ];
    }

    /**
     * Consecutive nights with the same occupancy, each day of the week at one
     * price, grouped into periods.
     *
     * @param array<string,array{period:array,standard:bool}> $nights
     */
    private static function ratePeriods(array $nights): array
    {
        $rates = [];
        $current = null;
        $previous = null;
        foreach ($nights as $night => $chosen) {
            $period = $chosen['period'];
            $weekday = Stay::weekday($night);
            $fits = $current !== null
                && $previous === Stay::addDays($night, -1)
                && $current['occupancy'] === $period['occupancy']
                && (!isset($current['seen'][$weekday]) || $current['seen'][$weekday] === $period['price']);
            if (!$fits) {
                if ($current !== null) {
                    $rates[] = self::closeRate($current);
                }
                $current = ['start' => $night, 'end' => $night, 'price' => $period['price'], 'occupancy' => $period['occupancy'], 'seen' => []];
            }
            $current['seen'][$weekday] = $period['price'];
            $current['end'] = $night;
            $previous = $night;
        }
        if ($current !== null) {
            $rates[] = self::closeRate($current);
        }

        return $rates;
    }

    private static function closeRate(array $current): array
    {
        $weekdays = [];
        foreach ($current['seen'] as $weekday => $price) {
            if ($price !== $current['price']) {
                $weekdays[$weekday] = $price;
            }
        }
        ksort($weekdays);

        return [
            'start' => $current['start'],
            'end' => $current['end'],
            'price' => $current['price'],
            'weekdays' => $weekdays,
            'people' => $current['occupancy']['people'],
            'extra_adult' => $current['occupancy']['extra_adult'],
            'extra_child' => $current['occupancy']['extra_child'],
            'children' => $current['occupancy']['children']
        ];
    }

    /**
     * Restrictions on arrival for the nights only a package with conditions
     * sells: its minimum and maximum stays and its days of arrival and of
     * departure.
     *
     * @param array<string,array{period:array,standard:bool}> $nights
     */
    private static function fallbackRestrictions(array $nights, array &$notes): array
    {
        $restrictions = [];
        $current = null;
        $noted = [];
        foreach ($nights as $night => $chosen) {
            $rule = null;
            if (!$chosen['standard']) {
                $period = $chosen['period'];
                $rule = [
                    'min_stay' => $period['min_nights'] > 1 ? $period['min_nights'] : null,
                    'max_stay' => $period['max_nights'] > 0 ? $period['max_nights'] : null,
                    'closed_arrival' => $period['day_start'] > 0 ? array_values(array_diff([1, 2, 3, 4, 5, 6, 7], [$period['day_start']])) : null,
                    'closed_departure' => $period['day_end'] > 0 ? array_values(array_diff([1, 2, 3, 4, 5, 6, 7], [$period['day_end']])) : null
                ];
                if (!isset($noted[$period['id']])) {
                    $noted[$period['id']] = true;
                    $notes[] = ['code' => 'package_as_standard', 'rate' => $period['id'], 'package' => $period['name']];
                }
            }
            // Nights without any rate cannot be booked: a restriction goes on across them.
            $continues = $current !== null && $rule !== null && $current['rule'] === $rule;
            if (!$continues && $current !== null) {
                $restrictions[] = ['start' => $current['start'], 'end' => $current['end']] + $current['rule'];
                $current = null;
            }
            if ($rule !== null) {
                $current = $current ?? ['start' => $night, 'end' => $night, 'rule' => $rule];
                $current['end'] = $night;
            }
        }
        if ($current !== null) {
            $restrictions[] = ['start' => $current['start'], 'end' => $current['end']] + $current['rule'];
        }

        return $restrictions;
    }

    /**
     * Offer of a package with conditions: its price compared, night by night,
     * with the standard price it replaces for the stays it accepts.
     *
     * @param array<string,array{period:array,standard:bool}> $nights
     */
    private static function plan(array $period, array $nights, array &$notes): ?array
    {
        $price = self::discounted($period['price'], $period);
        $differences = [];
        $ratios = [];
        $occupancy = true;
        for ($night = $period['start']; $night <= $period['last']; $night = Stay::addDays($night, 1)) {
            if (!in_array(Stay::weekday($night), $period['days'], true) || !isset($nights[$night]) || !$nights[$night]['standard']) {
                continue;
            }
            $standard = $nights[$night]['period'];
            $differences[] = $price - $standard['price'];
            if ($standard['price'] > 0) {
                $ratios[] = $price / $standard['price'] - 1;
            }
            $occupancy = $occupancy && $standard['occupancy'] === $period['occupancy'];
        }
        if ($differences === []) {
            // Only this package sells these nights: it gave their standard prices.
            return null;
        }

        $unique = array_values(array_unique($differences));
        if (count($unique) === 1) {
            if ($unique[0] === 0) {
                $notes[] = ['code' => 'plan_same_price', 'rate' => $period['id'], 'package' => $period['name']];
                return null;
            }
            $type = 'night';
            $adjustment = (float) $unique[0];
        } else {
            $type = 'percent';
            $adjustment = $ratios !== [] ? round(array_sum($ratios) / count($ratios) * 100, 2) : 0.0;
            $notes[] = ['code' => 'plan_average', 'rate' => $period['id'], 'package' => $period['name'], 'percent' => $adjustment];
        }
        if (!$occupancy) {
            $notes[] = ['code' => 'plan_occupancy', 'rate' => $period['id'], 'package' => $period['name']];
        }
        if ($adjustment > 0) {
            // The legacy charged it to the stays it accepted; an offer dearer than the standard rate is only chosen by a guest.
            $notes[] = ['code' => 'plan_dearer', 'rate' => $period['id'], 'package' => $period['name']];
        }
        if (count($period['days']) < 7) {
            $notes[] = ['code' => 'plan_days', 'rate' => $period['id'], 'package' => $period['name'], 'days' => $period['days']];
        }
        if ($period['day_start'] > 0 || $period['day_end'] > 0) {
            $notes[] = ['code' => 'plan_arrival_days', 'rate' => $period['id'], 'package' => $period['name']];
        }

        return [
            'title' => $period['name'],
            'rate' => $period['id'],
            'adjustment_type' => $type,
            'adjustment' => $adjustment,
            'min_nights' => $period['min_nights'] > 1 ? $period['min_nights'] : null,
            'max_nights' => $period['max_nights'] > 0 ? $period['max_nights'] : null,
            'stay_from' => $period['start'],
            'stay_until' => $period['last']
        ];
    }

    /**
     * Promotion of the discount of a period of standard prices.
     *
     * @param array<string,array{period:array,standard:bool}> $nights
     */
    private static function promotion(array $period, array $nights, array &$notes): array
    {
        // The discount only applied to the nights this period priced.
        for ($night = $period['start']; $night <= $period['last']; $night = Stay::addDays($night, 1)) {
            if (isset($nights[$night]) && $nights[$night]['period']['id'] !== $period['id']) {
                $notes[] = ['code' => 'promotion_shared_dates', 'rate' => $period['id'], 'package' => $period['name']];
                break;
            }
        }
        $percent = $period['discount_type'] === 'rate';

        return [
            'title' => $period['name'] . ' −' . self::number($period['discount']) . ($percent ? ' %' : ''),
            'rate' => $period['id'],
            'adjustment_type' => $percent ? 'percent' : 'night',
            'adjustment' => $percent ? -min(100.0, $period['discount']) : (float) -self::cents($period['discount']),
            'min_nights' => null,
            'max_nights' => null,
            'stay_from' => $period['start'],
            'stay_until' => $period['last']
        ];
    }

    private static function discounted(int $price, array $period): int
    {
        if ($period['discount'] <= 0) {
            return $price;
        }

        return $period['discount_type'] === 'fixed'
            ? max(0, $price - self::cents($period['discount']))
            : (int) round($price * (1 - min(100.0, $period['discount']) / 100));
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
