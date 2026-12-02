<?php

namespace DevCarl\Extensions\Multiresorts\Pricing;

/**
 * Form of the Taxes screen of a hotel: for each tax of the site, the value
 * of the hotel (empty to follow the site), its minimum age for a tax per
 * guest, or "not applicable here".
 */
final class TaxOverrideInput
{
    /**
     * @param array<string,mixed> $input Posted fields: taxes[id][value|min_age|disabled].
     * @param array<int,array{type:string}> $siteTaxes Taxes of the site, by id.
     * @return array{0:array<int,array{value:?float,min_age:?int,disabled:bool}>,1:array<string,string>} Overrides by tax id, errors by field (text keys).
     */
    public static function read(array $input, array $siteTaxes): array
    {
        $posted = is_array($input['taxes'] ?? null) ? $input['taxes'] : [];
        $overrides = [];
        $errors = [];
        foreach ($siteTaxes as $taxId => $tax) {
            $line = is_array($posted[$taxId] ?? null) ? $posted[$taxId] : [];
            $override = ['value' => null, 'min_age' => null, 'disabled' => !empty($line['disabled'])];
            $percent = in_array($tax['type'], [Tax::VAT, Tax::PERCENT], true);

            $raw = is_scalar($line['value'] ?? null) ? trim(str_replace([',', ' '], ['.', ''], (string) $line['value'])) : '';
            if ($raw !== '') {
                if (!is_numeric($raw) || (float) $raw < 0 || (float) $raw > ($percent ? 100 : 100000)) {
                    $errors['taxes.' . $taxId . '.value'] = 'MR_ERROR_AMOUNT';
                } else {
                    $override['value'] = round((float) $raw, 2);
                }
            }

            $age = is_scalar($line['min_age'] ?? null) ? trim((string) $line['min_age']) : '';
            if ($age !== '' && $tax['type'] === Tax::PER_GUEST_NIGHT) {
                if (!ctype_digit($age) || (int) $age > 99) {
                    $errors['taxes.' . $taxId . '.min_age'] = 'MR_ERROR_AGES';
                } else {
                    $override['min_age'] = (int) $age;
                }
            }
            $overrides[$taxId] = $override;
        }

        return [$overrides, $errors];
    }
}
