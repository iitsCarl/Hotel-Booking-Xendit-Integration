<?php

namespace DevCarl\Extensions\Multiresorts\Admin;

use DevCarl\Extensions\Multiresorts\Currency\ExchangeRateStore;
use DevCarl\Extensions\Multiresorts\Currency\ExchangeRates;
use DevCarl\Extensions\Multiresorts\Pricing\Stay;

/**
 * Section "Exchange rates" of the diagnostic screen of DevCarl CMS (filter
 * admin.diagnostics), for a site with more than one currency: the last
 * rates of the European Central Bank, and each currency shown without a
 * rate, whose prices stay in the main currency.
 */
final class ExchangeDiagnostics
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * @param array<int,array> $sections
     */
    public function sections(array $sections, $adminContext): array
    {
        $store = new ExchangeRateStore($this->db);
        $currencies = $store->currencies();
        if (count($currencies) < 2) {
            return $sections;
        }
        $texts = is_object($adminContext) && is_array($adminContext->texts ?? null) ? $adminContext->texts : [];
        $sections[] = [
            'title' => $texts['MR_RATES_TITLE'] ?? 'Exchange rates',
            'icon' => 'coins',
            'items' => self::items($currencies, $store->bank(), $store->typed(), Stay::today(), $texts)
        ];

        return $sections;
    }

    /**
     * @param array<int,array{code:string,sign:string,main:bool}> $currencies The main one first.
     * @param array{date:string,rates:array<string,float>,checked:int,error:string} $bank
     * @param array<string,float> $typed
     * @param array<string,string> $texts
     * @return array<int,array>
     */
    public static function items(array $currencies, array $bank, array $typed, string $today, array $texts): array
    {
        $text = static function (string $key, string $fallback) use ($texts): string {
            return is_string($texts[$key] ?? null) && $texts[$key] !== '' ? $texts[$key] : $fallback;
        };
        $main = '';
        foreach ($currencies as $currency) {
            if ($currency['main']) {
                $main = $currency['code'];
            }
        }
        $recent = ExchangeRates::recent($bank['date'], $today);
        $items = [[
            'label' => $text('MR_RATES_DIAG_BANK', 'Rates of the European Central Bank'),
            'value' => $bank['date'] !== '' ? $bank['date'] : $text('MR_RATES_DIAG_NEVER', 'never read'),
            'time' => $bank['checked'] > 0 ? $bank['checked'] : null,
            'status' => $recent && $bank['error'] === '' ? 'ok' : 'warning',
            'detail' => $bank['error'] !== '' ? $bank['error'] : (!$recent ? $text('MR_RATES_DIAG_OLD', 'Too old to be used: the rates typed in the Exchange rates screen are used alone.') : '')
        ]];
        foreach ($currencies as $currency) {
            if ($currency['code'] === $main) {
                continue;
            }
            $rate = ExchangeRates::rate($main, $currency['code'], $bank['rates'], $bank['date'], $typed, $today);
            $items[] = $rate !== null
                ? ['label' => $currency['code'], 'value' => '1 ' . $main . ' = ' . rtrim(rtrim(number_format($rate, 6, '.', ''), '0'), '.') . ' ' . $currency['code']
                    . (isset($typed[$currency['code']]) ? ' (' . $text('MR_RATES_DIAG_TYPED', 'rate typed') . ')' : ''), 'status' => 'ok']
                : ['label' => $currency['code'], 'value' => sprintf($text('MR_RATES_NO_RATE', 'No rate: prices stay in %s'), $main), 'status' => 'warning',
                    'detail' => $text('MR_RATES_DIAG_NO_RATE_HELP', 'Type its rate in the Exchange rates screen.')];
        }

        return $items;
    }
}
