<?php

namespace DevCarl\Extensions\Multiresorts\Admin;

use DevCarl\Admin\Controllers\ModuleController;
use DevCarl\Common\Services\Csrf;
use DevCarl\Extensions\Multiresorts\Currency\ExchangeRateStore;
use DevCarl\Extensions\Multiresorts\Currency\ExchangeRates;
use DevCarl\Extensions\Multiresorts\Currency\ExchangeTasks;
use DevCarl\Extensions\Multiresorts\Pricing\Stay;

/**
 * Exchange rates of the currencies of the site (module=exchange_rate): the
 * rate of the European Central Bank of each currency, read every few
 * hours, and the rate the administration types instead, the only one for
 * a currency the Bank does not publish. Visitors see the prices converted
 * at these rates, and pay in the main currency.
 */
class ExchangeRatesScreen extends ModuleController
{
    private const MODULE = 'exchange_rate';

    public function list($action = '', $display = '')
    {
        $store = new ExchangeRateStore($this->pms_db);
        if (in_array($action, ['save', 'refresh'], true)) {
            $this->act($action, $store);
            header('Location: module=' . self::MODULE . '&view=list', true, 303);
            exit;
        }
        $currencies = $store->currencies();
        $main = '';
        foreach ($currencies as $currency) {
            if ($currency['main']) {
                $main = $currency['code'];
            }
        }
        $bank = $store->bank();
        $typed = $store->typed();
        $today = Stay::today();
        $rows = [];
        foreach ($currencies as $currency) {
            if ($currency['code'] === $main) {
                continue;
            }
            $bankRate = ExchangeRates::rate($main, $currency['code'], $bank['rates'], $bank['date'], [], $today);
            $rows[] = $currency + [
                'bank' => $bankRate,
                'typed' => $typed[$currency['code']] ?? null,
                'used' => ExchangeRates::rate($main, $currency['code'], $bank['rates'], $bank['date'], $typed, $today)
            ];
        }
        $this->viewData = array_merge($this->viewData, [
            'rateMain' => $main,
            'rateRows' => $rows,
            'rateBank' => $bank,
            'rateBankRecent' => ExchangeRates::recent($bank['date'], $today),
            'rateSelector' => defined('PMS_CURRENCY_ENABLED') && (int) PMS_CURRENCY_ENABLED === 1,
            'rateEdit' => $this->adminContext->can(self::MODULE, 'edit'),
            'csrf_token' => Csrf::generateToken()
        ]);
        $this->render('list', 'module', $this->module->name);
    }

    public function form($action = '', $display = '')
    {
        header('Location: module=' . self::MODULE . '&view=list', true, 303);
        exit;
    }

    private function act(string $action, ExchangeRateStore $store): void
    {
        $texts = $this->adminContext->texts ?? [];
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST' || !Csrf::verifyToken('post')) {
            $_SESSION['msg_error'][] = $texts['BAD_TOKEN1'] ?? 'The security token is invalid.';
            return;
        }
        if (defined('PMS_DEMO') && PMS_DEMO == 1) {
            $_SESSION['msg_error'][] = $texts['MR_ERROR_DEMO'] ?? 'This action is disabled in the demo mode';
            return;
        }
        if (!$this->adminContext->can(self::MODULE, 'edit')) {
            $_SESSION['msg_error'][] = $texts['MR_ERROR_ACCESS'] ?? 'This item does not exist or belongs to another hotel.';
            return;
        }
        if ($action === 'refresh') {
            (new ExchangeTasks($this->pms_db))->update();
            $bank = $store->bank();
            if ($bank['error'] !== '') {
                $_SESSION['msg_error'][] = $texts['MR_RATES_BANK_FAILED'] ?? 'The rates of the European Central Bank could not be read: the rates read before are kept.';
            } else {
                $_SESSION['msg_success'][] = $texts['MR_RATES_BANK_DONE'] ?? 'The rates of the European Central Bank are up to date.';
            }
            return;
        }
        // Typed rates: one per currency of the site, an empty field goes back to the rate of the Bank.
        $codes = array_column($store->currencies(), 'code');
        $typed = [];
        $invalid = false;
        foreach (is_array($_POST['rate'] ?? null) ? $_POST['rate'] : [] as $code => $value) {
            if (!is_string($code) || !in_array($code, $codes, true) || !is_scalar($value) || trim((string) $value) === '') {
                continue;
            }
            $rate = ExchangeRates::typed($value);
            if ($rate === null) {
                $invalid = true;
                continue;
            }
            $typed[$code] = $rate;
        }
        if ($invalid) {
            $_SESSION['msg_error'][] = $texts['MR_RATES_INVALID'] ?? 'A rate is a positive number, such as 1.0845: the others are saved.';
        }
        if ($store->saveTyped($typed)) {
            $_SESSION['msg_success'][] = $texts['MR_RATES_SAVED'] ?? 'The exchange rates are saved.';
        }
    }
}
