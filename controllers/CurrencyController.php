<?php

namespace DevCarl\Controllers;

use DevCarl\Common\Services\Csrf;
use DevCarl\Common\Utils\DbUtils;
use DevCarl\Common\Utils\UrlUtils;

class CurrencyController
{
    private $pms_db;

    public function __construct($db)
    {
        $this->pms_db = $db;
    }

    /**
     * Select a display currency without accepting presentation data from the client.
     */
    public function select()
    {
        header('Cache-Control: no-store, private');

        if (!defined('PMS_CURRENCY_ENABLED') || (int) PMS_CURRENCY_ENABLED !== 1) {
            http_response_code(404);
            exit('Not Found');
        }
        if (!Csrf::verifyToken('post')) {
            http_response_code(403);
            exit('Invalid CSRF token');
        }

        $currencyId = filter_var($_POST['currency_id'] ?? null, FILTER_VALIDATE_INT);
        if ($currencyId === false || $currencyId <= 0) {
            http_response_code(422);
            exit('Invalid currency');
        }

        $trashExclusion = DbUtils::dbTrashExclusion($this->pms_db, 'currency', 'pm_currency');
        $statement = $this->pms_db->prepare(
            'SELECT code, sign FROM pm_currency WHERE id = :id'
            . ($trashExclusion !== '' ? ' AND ' . $trashExclusion : '')
            . ' LIMIT 1'
        );
        if (!$statement->execute([':id' => $currencyId])) {
            http_response_code(503);
            exit('Unable to select currency');
        }

        $currency = $statement->fetch(\PDO::FETCH_ASSOC);
        $code = strtoupper(trim((string) ($currency['code'] ?? '')));
        $sign = trim((string) ($currency['sign'] ?? ''));
        if (!preg_match('/^[A-Z]{3,5}$/', $code) || $sign === '' || mb_strlen($sign) > 8) {
            http_response_code(422);
            exit('Invalid currency');
        }

        $_SESSION['currency'] = ['code' => $code];

        $returnPath = is_string($_POST['return_path'] ?? null)
            ? trim($_POST['return_path'])
            : '';
        if ($returnPath === '' || strlen($returnPath) > 2048) {
            $returnPath = DOCBASE;
        }
        UrlUtils::redirectLocal($returnPath, 303);
    }
}
