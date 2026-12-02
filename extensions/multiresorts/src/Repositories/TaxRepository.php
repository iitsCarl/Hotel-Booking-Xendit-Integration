<?php

namespace DevCarl\Extensions\Multiresorts\Repositories;

use PDO;
use DevCarl\Common\Utils\DbUtils;

/**
 * Taxes of the Taxes screen of a hotel: those of the site with what the hotel
 * replaces (pm_tax_hotel), and those of the hotel only. Values as stored:
 * a percentage, or an amount in the currency.
 */
final class TaxRepository
{
    /** @var PDO */
    private $db;
    /** @var int */
    private $lang;

    /**
     * @param PDO $db
     */
    public function __construct($db, int $lang)
    {
        $this->db = $db;
        $this->lang = $lang;
    }

    /**
     * @return array<int,array{id:int,name:string,type:string,value:float,min_age:int,checked:bool}> Taxes of the site (no hotel given), by id, in their order.
     */
    public function siteTaxes(): array
    {
        return $this->taxes("(t.hotels IS NULL OR t.hotels = '')", []);
    }

    /**
     * @return array<int,array{id:int,name:string,type:string,value:float,min_age:int,checked:bool}> Taxes naming the hotel, by id.
     */
    public function hotelTaxes(int $hotelId): array
    {
        return $this->taxes('FIND_IN_SET(:hotel, t.hotels) > 0', [':hotel' => $hotelId]);
    }

    /**
     * @return array<int,array{value:?float,min_age:?int,disabled:bool}> Tax id => what the hotel replaces.
     */
    public function overrides(int $hotelId): array
    {
        $statement = $this->db->prepare('SELECT id_tax, value, min_age, disabled FROM pm_tax_hotel WHERE id_hotel = :hotel');
        $overrides = [];
        if ($statement !== false && $statement->execute([':hotel' => $hotelId])) {
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $overrides[(int) $row['id_tax']] = [
                    'value' => $row['value'] !== null ? (float) $row['value'] : null,
                    'min_age' => $row['min_age'] !== null ? (int) $row['min_age'] : null,
                    'disabled' => (int) $row['disabled'] === 1
                ];
            }
        }

        return $overrides;
    }

    /**
     * Replace what a hotel changes in the taxes of the site; a tax without
     * any change is removed, so that it follows the site again.
     *
     * @param array<int,array{value:?float,min_age:?int,disabled:bool}> $overrides Tax id => override.
     */
    public function saveOverrides(int $hotelId, array $overrides): bool
    {
        $this->db->beginTransaction();
        try {
            $this->db->prepare('DELETE FROM pm_tax_hotel WHERE id_hotel = :hotel')->execute([':hotel' => $hotelId]);
            $insert = $this->db->prepare('INSERT INTO pm_tax_hotel (id_tax, id_hotel, value, min_age, disabled) VALUES (:tax, :hotel, :value, :min_age, :disabled)');
            foreach ($overrides as $taxId => $override) {
                if ($override['value'] === null && $override['min_age'] === null && !$override['disabled']) {
                    continue;
                }
                $insert->execute([
                    ':tax' => (int) $taxId,
                    ':hotel' => $hotelId,
                    ':value' => $override['value'] === null ? null : number_format($override['value'], 2, '.', ''),
                    ':min_age' => $override['min_age'],
                    ':disabled' => $override['disabled'] ? 1 : 0
                ]);
            }
            $this->db->commit();
        } catch (\Throwable $exception) {
            $this->db->rollBack();
            error_log('Multiresorts tax overrides: ' . $exception->getMessage());
            return false;
        }

        return true;
    }

    /**
     * @param array<string,int> $params
     * @return array<int,array{id:int,name:string,type:string,value:float,min_age:int,checked:bool}>
     */
    private function taxes(string $condition, array $params): array
    {
        $trash = DbUtils::dbTrashExclusion($this->db, 'tax', 't');
        $statement = $this->db->prepare(
            'SELECT t.id, t.name, t.type, t.value, t.min_age, t.checked FROM pm_tax t WHERE t.lang = :lang AND ' . $condition
            . ($trash !== '' ? ' AND ' . $trash : '') . ' ORDER BY t.`rank`, t.id'
        );
        $taxes = [];
        if ($statement !== false && $statement->execute($params + [':lang' => $this->lang])) {
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $taxes[(int) $row['id']] = [
                    'id' => (int) $row['id'],
                    'name' => (string) $row['name'],
                    'type' => (string) $row['type'],
                    'value' => (float) $row['value'],
                    'min_age' => (int) $row['min_age'],
                    'checked' => (int) $row['checked'] === 1
                ];
            }
        }

        return $taxes;
    }
}
