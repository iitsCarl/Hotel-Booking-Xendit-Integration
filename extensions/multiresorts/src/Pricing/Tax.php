<?php

namespace DevCarl\Extensions\Multiresorts\Pricing;

/**
 * Tax or mandatory fee of a hotel.
 *
 * VAT is included in the room prices and only broken down; the other types are
 * added to the total displayed to the guest: a percentage of the room amount,
 * or a fixed amount per guest and night (tourist tax, from a minimum age),
 * per night or per stay.
 */
final class Tax
{
    public const VAT = 'vat';
    public const PERCENT = 'percent';
    public const PER_GUEST_NIGHT = 'person_night';
    public const PER_NIGHT = 'night';
    public const PER_STAY = 'stay';

    public const TYPES = [self::VAT, self::PERCENT, self::PER_GUEST_NIGHT, self::PER_NIGHT, self::PER_STAY];

    /** @var int */
    public $id;
    /** @var string */
    public $name;
    /** @var string */
    public $type;
    /** @var float Percentage for VAT and percentages, amount in cents otherwise. */
    public $value;
    /** @var int Guests younger than this age are exempt from a per guest tax. */
    public $minAge;
    /** @var bool A tax of the site, applying to every hotel, which a hotel may replace (TaxOverrides). */
    public $shared = false;

    public function __construct(int $id, string $name, string $type, float $value, int $minAge = 0)
    {
        if (!in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException("Unknown tax type \"{$type}\".");
        }
        $this->id = $id;
        $this->name = $name;
        $this->type = $type;
        $this->value = max(0.0, $value);
        $this->minAge = max(0, $minAge);
    }

    public function isIncluded(): bool
    {
        return $this->type === self::VAT;
    }

    /**
     * Amount of the tax for a stay, in cents. For VAT, the part of the room
     * amount it represents.
     */
    public function amount(int $roomAmount, Stay $stay): int
    {
        switch ($this->type) {
            case self::VAT:
                return $roomAmount - (int) round($roomAmount / (1 + $this->value / 100));
            case self::PERCENT:
                return (int) round($roomAmount * $this->value / 100);
            case self::PER_GUEST_NIGHT:
                $minAge = $this->minAge;
                $guests = $stay->adults + count(array_filter($stay->childrenAges, static function ($age) use ($minAge) {
                    return $age >= $minAge;
                }));
                return (int) round($this->value) * $guests * $stay->nightCount();
            case self::PER_NIGHT:
                return (int) round($this->value) * $stay->nightCount();
            default:
                return (int) round($this->value);
        }
    }
}
