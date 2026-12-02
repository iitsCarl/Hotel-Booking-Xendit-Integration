<?php

namespace DevCarl\Extensions\Multiresorts\Admin\Rates;

use DevCarl\Extensions\Multiresorts\Pricing\Stay;

/**
 * Parsing and validation of the values sent by the rates screen. Failures
 * throw a RatesInputException whose message is an admin text key.
 */
final class RatesInput
{
    public const MAX_PERIOD_DAYS = 731;

    /**
     * Amount typed by a user ("12,5", "12.50"), as a decimal string, or null
     * when empty.
     */
    public static function amount($value, string $error = 'MR_ERROR_AMOUNT'): ?string
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }
        if (!is_scalar($value)) {
            throw new RatesInputException($error);
        }
        $value = str_replace([' ', "\u{a0}", "\u{202f}", ','], ['', '', '', '.'], trim((string) $value));
        if (!preg_match('/^\d{1,7}(?:\.\d{1,2})?$/', $value)) {
            throw new RatesInputException($error);
        }

        return number_format((float) $value, 2, '.', '');
    }

    /**
     * Whole number between bounds, or null when empty.
     */
    public static function integer($value, int $min, int $max, string $error): ?int
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }
        if (!is_scalar($value) || !preg_match('/^\d{1,6}$/', trim((string) $value)) || (int) $value < $min || (int) $value > $max) {
            throw new RatesInputException($error);
        }

        return (int) $value;
    }

    public static function date($value): string
    {
        if (!is_string($value) || !Stay::isDate($value)) {
            throw new RatesInputException('MR_ERROR_DATES');
        }

        return $value;
    }

    /**
     * @return array{0:string,1:string} First and last dates, in order and at most two years apart.
     */
    public static function period($start, $end): array
    {
        $start = self::date($start);
        $end = self::date($end);
        if ($end < $start || Stay::daysBetween($start, $end) >= self::MAX_PERIOD_DAYS) {
            throw new RatesInputException('MR_ERROR_DATES');
        }

        return [$start, $end];
    }

    /**
     * ISO weekdays, or null when the rule is inherited.
     *
     * @return int[]|null
     */
    public static function weekdays($value): ?array
    {
        if ($value === null) {
            return null;
        }
        if (!is_array($value)) {
            throw new RatesInputException('MR_ERROR_RULES');
        }
        $days = [];
        foreach ($value as $day) {
            if (!is_scalar($day) || !preg_match('/^[1-7]$/', (string) $day)) {
                throw new RatesInputException('MR_ERROR_RULES');
            }
            $days[(int) $day] = (int) $day;
        }
        ksort($days);

        return array_values($days);
    }

    /**
     * Age brackets as stored (JSON), or null when inherited.
     */
    public static function childPrices($value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_array($value) || count($value) > 10) {
            throw new RatesInputException('MR_ERROR_CHILDREN');
        }

        $brackets = [];
        foreach ($value as $bracket) {
            if (!is_array($bracket)) {
                throw new RatesInputException('MR_ERROR_CHILDREN');
            }
            $min = self::integer($bracket['min'] ?? null, 0, Stay::MAX_CHILD_AGE, 'MR_ERROR_CHILDREN');
            $max = self::integer($bracket['max'] ?? null, 0, Stay::MAX_CHILD_AGE, 'MR_ERROR_CHILDREN');
            $price = self::amount($bracket['price'] ?? null, 'MR_ERROR_CHILDREN');
            if ($min === null || $max === null || $price === null || $max < $min) {
                throw new RatesInputException('MR_ERROR_CHILDREN');
            }
            $brackets[] = ['min' => $min, 'max' => $max, 'price' => $price];
        }
        usort($brackets, static function (array $a, array $b) {
            return $a['min'] <=> $b['min'];
        });
        for ($i = 1, $count = count($brackets); $i < $count; $i++) {
            if ($brackets[$i]['min'] <= $brackets[$i - 1]['max']) {
                throw new RatesInputException('MR_ERROR_CHILDREN');
            }
        }

        return json_encode($brackets);
    }

    /**
     * Occupancy pricing fields (people, extra_adult, extra_child, children),
     * each null when inherited.
     *
     * @return array{people:?int,extra_adult:?string,extra_child:?string,children:?string}
     */
    public static function occupancy($value): array
    {
        $value = is_array($value) ? $value : [];

        return [
            'people' => self::integer($value['people'] ?? null, 0, 50, 'MR_ERROR_OCCUPANCY'),
            'extra_adult' => self::amount($value['extra_adult'] ?? null),
            'extra_child' => self::amount($value['extra_child'] ?? null),
            'children' => self::childPrices($value['children'] ?? null)
        ];
    }

    /**
     * Restriction rules, each null when inherited.
     *
     * @return array{min_stay:?int,max_stay:?int,closed_arrival:?string,closed_departure:?string,stop_sell:?string}
     */
    public static function rules($value): array
    {
        $value = is_array($value) ? $value : [];
        $arrival = self::weekdays($value['closed_arrival'] ?? null);
        $departure = self::weekdays($value['closed_departure'] ?? null);
        $stopSell = $value['stop_sell'] ?? null;
        if ($stopSell !== null && !is_bool($stopSell)) {
            throw new RatesInputException('MR_ERROR_RULES');
        }

        $rules = [
            'min_stay' => self::integer($value['min_stay'] ?? null, 0, 365, 'MR_ERROR_RULES'),
            'max_stay' => self::integer($value['max_stay'] ?? null, 0, 365, 'MR_ERROR_RULES'),
            'closed_arrival' => $arrival !== null ? implode(',', $arrival) : null,
            'closed_departure' => $departure !== null ? implode(',', $departure) : null,
            'stop_sell' => $stopSell === null ? null : ($stopSell ? '1' : '0')
        ];
        if ($rules['min_stay'] !== null && $rules['max_stay'] !== null && $rules['max_stay'] > 0 && $rules['max_stay'] < $rules['min_stay']) {
            throw new RatesInputException('MR_ERROR_RULES');
        }

        return $rules;
    }
}
