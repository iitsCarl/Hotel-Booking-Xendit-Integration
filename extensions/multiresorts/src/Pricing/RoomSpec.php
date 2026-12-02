<?php

namespace DevCarl\Extensions\Multiresorts\Pricing;

/**
 * Capacity and stock of a room type, as used by the price calculator.
 */
final class RoomSpec
{
    /** @var int */
    public $id;
    /** @var int */
    public $hotelId;
    /** @var int Number of identical rooms. */
    public $stock;
    /** @var int */
    public $maxAdults;
    /** @var int */
    public $maxChildren;
    /** @var int */
    public $maxPeople;
    /** @var int */
    public $minPeople;

    public function __construct(int $id, int $hotelId, int $stock, int $maxAdults, int $maxChildren, int $maxPeople, int $minPeople = 1)
    {
        $this->id = $id;
        $this->hotelId = $hotelId;
        $this->stock = max(0, $stock);
        $this->maxAdults = max(0, $maxAdults);
        $this->maxChildren = max(0, $maxChildren);
        $this->maxPeople = max(0, $maxPeople);
        $this->minPeople = max(1, $minPeople);
    }
}
