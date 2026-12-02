<?php

namespace DevCarl\Extensions\Multiresorts\Pricing;

/**
 * Nightly price of a room over a period, amounts in cents.
 *
 * The price covers the base occupancy; extra adults and children beyond it
 * pay supplements. A base occupancy of 0 means a price per person: every
 * guest pays a supplement. A child outside the age brackets pays the child
 * supplement, or the adult supplement when none is set (0 makes it free).
 */
final class Rate
{
    /** @var int */
    public $id;
    /** @var int */
    public $roomId;
    /** @var string First night covered (Y-m-d). */
    public $start;
    /** @var string Last night covered (Y-m-d), included. */
    public $end;
    /** @var int */
    public $price;
    /** @var array<int,int> ISO weekday (1-7) => price replacing $price that day. */
    public $weekdayPrices;
    /** @var int */
    public $baseOccupancy;
    /** @var int Supplement per extra adult and night. */
    public $extraAdult;
    /** @var int|null Supplement per extra child and night when no age bracket matches; null charges the adult supplement. */
    public $extraChild;
    /** @var array<int,array{min:int,max:int,price:int}> Supplement per extra child by age. */
    public $childPrices;

    /**
     * @param array<int,int> $weekdayPrices
     * @param array<int,array{min:int,max:int,price:int}> $childPrices
     */
    public function __construct(
        int $id,
        int $roomId,
        string $start,
        string $end,
        int $price,
        array $weekdayPrices = [],
        int $baseOccupancy = 2,
        int $extraAdult = 0,
        ?int $extraChild = null,
        array $childPrices = []
    ) {
        $this->id = $id;
        $this->roomId = $roomId;
        $this->start = $start;
        $this->end = $end;
        $this->price = max(0, $price);
        $this->weekdayPrices = array_filter($weekdayPrices, static function ($value, $day) {
            return is_int($value) && $value >= 0 && $day >= 1 && $day <= 7;
        }, ARRAY_FILTER_USE_BOTH);
        $this->baseOccupancy = max(0, $baseOccupancy);
        $this->extraAdult = max(0, $extraAdult);
        $this->extraChild = $extraChild !== null ? max(0, $extraChild) : null;
        $this->childPrices = $childPrices;
    }

    /**
     * Rate whose occupancy pricing is already resolved (period, room, hotel).
     *
     * @param array<int,int> $weekdayPrices
     */
    public static function withOccupancy(int $id, int $roomId, string $start, string $end, int $price, array $weekdayPrices, OccupancyPricing $occupancy): self
    {
        $resolved = $occupancy->inherit(OccupancyPricing::fallback());

        return new self(
            $id,
            $roomId,
            $start,
            $end,
            $price,
            $weekdayPrices,
            (int) $resolved->people,
            (int) $resolved->extraAdult,
            $resolved->extraChild,
            $resolved->childPrices ?? []
        );
    }

    public function covers(string $night): bool
    {
        return $night >= $this->start && $night <= $this->end;
    }

    /**
     * Number of nights of the period, used to prefer the most specific rate.
     */
    public function length(): int
    {
        return Stay::daysBetween($this->start, $this->end) + 1;
    }

    /**
     * Price of one night for the given guests.
     *
     * Adults fill the base occupancy first, then the oldest children; the
     * remaining guests pay their supplement.
     *
     * @param int[] $childrenAges
     */
    public function nightPrice(string $night, int $adults, array $childrenAges): int
    {
        $price = $this->baseOccupancy > 0 ? ($this->weekdayPrices[Stay::weekday($night)] ?? $this->price) : 0;
        $freeSlots = $this->baseOccupancy;

        $extraAdults = max(0, $adults - $freeSlots);
        $freeSlots = max(0, $freeSlots - $adults);
        $price += $extraAdults * $this->extraAdult;

        rsort($childrenAges);
        foreach (array_slice($childrenAges, $freeSlots) as $age) {
            $price += $this->childSupplement($age);
        }

        return $price;
    }

    private function childSupplement(int $age): int
    {
        foreach ($this->childPrices as $bracket) {
            if ($age >= $bracket['min'] && $age <= $bracket['max']) {
                return max(0, $bracket['price']);
            }
        }

        return $this->extraChild ?? $this->extraAdult;
    }
}
