<?php

namespace DevCarl\Extensions\Multiresorts\Pricing;

/**
 * Occupancy pricing set on a hotel, a room or a rate period, amounts in cents.
 * A null value inherits from the level above: period, then room, then hotel.
 */
final class OccupancyPricing
{
    /** @var int|null Guests covered by the nightly price, 0 for a price per person. */
    public $people;
    /** @var int|null Supplement per extra adult and night. */
    public $extraAdult;
    /** @var int|null Supplement per extra child and night outside the age brackets; null charges the adult supplement. */
    public $extraChild;
    /** @var array<int,array{min:int,max:int,price:int}>|null Supplements by age; a list replaces the inherited one. */
    public $childPrices;

    /**
     * @param array<int,array{min:int,max:int,price:int}>|null $childPrices
     */
    public function __construct(?int $people = null, ?int $extraAdult = null, ?int $extraChild = null, ?array $childPrices = null)
    {
        $this->people = $people !== null ? max(0, $people) : null;
        $this->extraAdult = $extraAdult !== null ? max(0, $extraAdult) : null;
        $this->extraChild = $extraChild !== null ? max(0, $extraChild) : null;
        $this->childPrices = $childPrices;
    }

    /**
     * Values used when no level sets them: two guests included, no supplement.
     */
    public static function fallback(): self
    {
        return new self(2, 0, null, []);
    }

    /**
     * This level completed with the values of its parent.
     */
    public function inherit(self $parent): self
    {
        return new self(
            $this->people ?? $parent->people,
            $this->extraAdult ?? $parent->extraAdult,
            $this->extraChild ?? $parent->extraChild,
            $this->childPrices ?? $parent->childPrices
        );
    }
}
