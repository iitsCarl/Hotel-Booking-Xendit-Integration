<?php

namespace DevCarl\Extensions\Multiresorts\Pricing;

/**
 * Taxes of the site replaced by a hotel: VAT, tourist tax and the like are
 * the same in principle everywhere but not in value (the VAT rate of the
 * country, the tourist tax of the town). A tax of the site applies to every
 * hotel with its value; a hotel may give its own value or minimum age, or
 * declare the tax not applicable. An empty value inherits. The taxes of a
 * hotel only keep their own values.
 */
final class TaxOverrides
{
    /**
     * @param Tax[] $taxes Taxes applying to a hotel: those of the site ($shared) and its own.
     * @param array<int,array{value:?float,minAge:?int,disabled:bool}> $overrides Tax id => what the hotel replaces; the value in the unit of the tax (percentage, or cents).
     * @return Tax[] Taxes in force for the hotel, in their order.
     */
    public static function apply(array $taxes, array $overrides): array
    {
        $result = [];
        foreach ($taxes as $tax) {
            $override = $tax->shared ? ($overrides[$tax->id] ?? null) : null;
            if ($override === null) {
                $result[] = $tax;
                continue;
            }
            if (!empty($override['disabled'])) {
                continue;
            }
            $hotelTax = new Tax(
                $tax->id,
                $tax->name,
                $tax->type,
                $override['value'] ?? $tax->value,
                $override['minAge'] ?? $tax->minAge
            );
            $hotelTax->shared = true;
            $result[] = $hotelTax;
        }

        return $result;
    }
}
