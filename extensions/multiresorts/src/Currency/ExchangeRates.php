<?php

namespace DevCarl\Extensions\Multiresorts\Currency;

/**
 * Prices shown in the currency a visitor chooses, as the platforms do: the
 * site sells and charges in its main currency, and shows the others at an
 * indicative rate.
 *
 * The rates come from the daily reference rates of the European Central
 * Bank (about thirty currencies, against the euro, published on working
 * days), crossed for a site selling in another currency. A rate typed by
 * the administration wins over them, and is the only one for a currency the
 * Bank does not publish. A price is never shown converted without a rate,
 * nor at a rate older than MAX_AGE_DAYS: it stays in the main currency.
 *
 * Pure: the rates come from ExchangeRateStore.
 */
final class ExchangeRates
{
    public const ECB_URL = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml';
    /** The Bank publishes on working days: a week of holidays leaves a rate of a few days. */
    public const MAX_AGE_DAYS = 14;

    /**
     * Rates of the daily file of the Bank, against the euro.
     *
     * @return array{date:string,rates:array<string,float>}|null Null when the file is not the one expected.
     */
    public static function parseEcb(string $xml): ?array
    {
        if (!preg_match('/<Cube\s+time=["\'](\d{4}-\d{2}-\d{2})["\']/', $xml, $day)) {
            return null;
        }
        preg_match_all('/<Cube\s+currency=["\']([A-Z]{3})["\']\s+rate=["\']([0-9]+(?:\.[0-9]+)?)["\']\s*\/?>/', $xml, $matches, PREG_SET_ORDER);
        $rates = ['EUR' => 1.0];
        foreach ($matches as [, $code, $rate]) {
            if ((float) $rate > 0) {
                $rates[$code] = (float) $rate;
            }
        }

        return count($rates) >= 10 ? ['date' => $day[1], 'rates' => $rates] : null;
    }

    /**
     * Price of one unit of the main currency in the currency shown: the rate
     * typed by the administration, else that of the Bank while it is recent,
     * else none.
     *
     * @param array<string,float> $bank Rates of the Bank against the euro.
     * @param string $bankDate Day of the rates of the Bank (Y-m-d).
     * @param array<string,float> $typed Rates typed by the administration: code => units for one unit of the main currency.
     */
    public static function rate(string $main, string $shown, array $bank, string $bankDate, array $typed, string $today): ?float
    {
        $main = strtoupper($main);
        $shown = strtoupper($shown);
        if ($main === $shown) {
            return 1.0;
        }
        if (isset($typed[$shown]) && is_numeric($typed[$shown]) && (float) $typed[$shown] > 0) {
            return (float) $typed[$shown];
        }
        if (!self::recent($bankDate, $today) || empty($bank[$main]) || empty($bank[$shown])) {
            return null;
        }

        return (float) $bank[$shown] / (float) $bank[$main];
    }

    /**
     * Whether rates of a day may still be used.
     */
    public static function recent(string $date, string $today): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }
        $days = (strtotime($today . ' 00:00:00 UTC') - strtotime($date . ' 00:00:00 UTC')) / 86400;

        return $days >= -1 && $days <= self::MAX_AGE_DAYS;
    }

    /**
     * An amount in cents of the main currency, in cents of the currency shown.
     */
    public static function convert(int $cents, float $rate): int
    {
        return (int) round($cents * $rate);
    }

    /**
     * A rate typed in the administration ("1,0845" or "1.0845"), null when empty or not a positive number.
     *
     * @param mixed $value
     */
    public static function typed($value): ?float
    {
        $value = is_scalar($value) ? str_replace([',', ' '], ['.', ''], trim((string) $value)) : '';
        if ($value === '' || !is_numeric($value) || (float) $value <= 0 || (float) $value > 1000000) {
            return null;
        }

        return round((float) $value, 6);
    }
}
