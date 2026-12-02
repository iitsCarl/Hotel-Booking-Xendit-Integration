<?php

namespace DevCarl\Extensions\Multiresorts\Currency;

use DevCarl\Common\Services\OptionStore;
use DevCarl\Common\Utils\DbUtils;
use DevCarl\Extensions\Multiresorts\Settings;

/**
 * Exchange rates of the site, in the options of the extension: those of
 * the European Central Bank, with the day of their publication and the
 * last attempt to read them, and those typed by the administration.
 */
final class ExchangeRateStore
{
    public const BANK = 'exchange_bank';
    public const TYPED = 'exchange_typed';

    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * @return array{date:string,rates:array<string,float>,checked:int,error:string}
     */
    public function bank(): array
    {
        $bank = (new OptionStore($this->db))->get(Settings::SCOPE, self::BANK, []);
        $bank = is_array($bank) ? $bank : [];

        return [
            'date' => is_string($bank['date'] ?? null) ? $bank['date'] : '',
            'rates' => is_array($bank['rates'] ?? null) ? array_map('floatval', $bank['rates']) : [],
            'checked' => (int) ($bank['checked'] ?? 0),
            'error' => is_string($bank['error'] ?? null) ? $bank['error'] : ''
        ];
    }

    /**
     * Rates read from the Bank, or the error of the attempt; the rates read before are kept.
     *
     * @param array{date:string,rates:array<string,float>}|null $read See ExchangeRates::parseEcb().
     */
    public function saveBank(?array $read, int $now, string $error = ''): void
    {
        $bank = $this->bank();
        if ($read !== null) {
            $bank['date'] = $read['date'];
            $bank['rates'] = $read['rates'];
        }
        $bank['checked'] = $now;
        $bank['error'] = $read !== null ? '' : mb_substr($error, 0, 250);
        (new OptionStore($this->db))->set(Settings::SCOPE, self::BANK, $bank);
    }

    /**
     * @return array<string,float> Code => units for one unit of the main currency.
     */
    public function typed(): array
    {
        $typed = (new OptionStore($this->db))->get(Settings::SCOPE, self::TYPED, []);
        $rates = [];
        foreach (is_array($typed) ? $typed : [] as $code => $rate) {
            $rate = ExchangeRates::typed($rate);
            if (is_string($code) && preg_match('/^[A-Z]{3}$/', $code) && $rate !== null) {
                $rates[$code] = $rate;
            }
        }

        return $rates;
    }

    /**
     * @param array<string,float> $rates Code => rate; a missing code goes back to the rate of the Bank.
     */
    public function saveTyped(array $rates): bool
    {
        return (new OptionStore($this->db))->set(Settings::SCOPE, self::TYPED, $rates);
    }

    /**
     * Rate of the currency shown against the main currency, null without one.
     */
    public function rate(string $main, string $shown, string $today): ?float
    {
        if (strtoupper($main) === strtoupper($shown)) {
            return 1.0;
        }
        $bank = $this->bank();

        return ExchangeRates::rate($main, $shown, $bank['rates'], $bank['date'], $this->typed(), $today);
    }

    /**
     * Currencies of the Currencies module, the main one first.
     *
     * @return array<int,array{code:string,sign:string,main:bool}>
     */
    public function currencies(): array
    {
        $exclusion = DbUtils::dbTrashExclusion($this->db, 'currency', 'pm_currency');
        $statement = $this->db->query('SELECT code, sign, `main` FROM pm_currency' . ($exclusion !== '' ? ' WHERE ' . $exclusion : '') . ' ORDER BY `main` DESC, `rank`, id');
        $currencies = [];
        foreach ($statement !== false ? $statement->fetchAll(\PDO::FETCH_ASSOC) : [] as $row) {
            $code = strtoupper(trim((string) $row['code']));
            if (preg_match('/^[A-Z]{3}$/', $code)) {
                $currencies[] = ['code' => $code, 'sign' => (string) $row['sign'], 'main' => (int) $row['main'] === 1];
            }
        }

        return $currencies;
    }
}
