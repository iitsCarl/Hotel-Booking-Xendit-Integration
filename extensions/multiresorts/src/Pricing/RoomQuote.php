<?php

namespace DevCarl\Extensions\Multiresorts\Pricing;

/**
 * Result of a search for one room type: whether it can host the stay and the
 * offers of its rate plans, the standard offer first.
 */
final class RoomQuote
{
    public const OCCUPANCY = 'occupancy';
    public const SOLD_OUT = 'sold_out';
    public const NO_RATE = 'no_rate';
    public const STOP_SELL = 'stop_sell';
    public const MIN_STAY = 'min_stay';
    public const MAX_STAY = 'max_stay';
    public const CLOSED_ARRIVAL = 'closed_arrival';
    public const CLOSED_DEPARTURE = 'closed_departure';

    /** @var RoomSpec */
    public $room;
    /** @var string[] Reasons why the room cannot host the stay. */
    public $reasons;
    /** @var int|null Minimum stay required at this arrival date. */
    public $minStay;
    /** @var int|null Maximum stay allowed at this arrival date. */
    public $maxStay;
    /** @var int Rooms of this type still available on every night. */
    public $availableUnits;
    /** @var Offer[] */
    public $offers;

    /**
     * @param string[] $reasons
     * @param Offer[] $offers
     */
    public function __construct(RoomSpec $room, array $reasons, ?int $minStay, ?int $maxStay, int $availableUnits, array $offers)
    {
        $this->room = $room;
        $this->reasons = array_values(array_unique($reasons));
        $this->minStay = $minStay;
        $this->maxStay = $maxStay;
        $this->availableUnits = max(0, $availableUnits);
        $this->offers = $offers;
    }

    public function isAvailable(): bool
    {
        return $this->reasons === [] && $this->bestOffer() !== null;
    }

    /**
     * Cheapest bookable offer, or null.
     */
    public function bestOffer(): ?Offer
    {
        $best = null;
        foreach ($this->offers as $offer) {
            if ($offer->available && ($best === null || $offer->total < $best->total)) {
                $best = $offer;
            }
        }

        return $best;
    }
}
