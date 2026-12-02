<?php

namespace DevCarl\Extensions\Multiresorts\Booking;

use DevCarl\Extensions\Multiresorts\Pricing\ExtraService;
use DevCarl\Extensions\Multiresorts\Pricing\Rate;
use DevCarl\Extensions\Multiresorts\Pricing\RatePlan;
use DevCarl\Extensions\Multiresorts\Pricing\Restriction;
use DevCarl\Extensions\Multiresorts\Pricing\RoomSpec;
use DevCarl\Extensions\Multiresorts\Pricing\Tax;

/**
 * Pricing rules and availability of a hotel over a stay.
 */
final class SearchContext
{
    /** @var int */
    public $hotelId;
    /** @var array<int,RoomSpec> */
    public $rooms;
    /** @var Rate[] */
    public $rates;
    /** @var Restriction[] */
    public $restrictions;
    /** @var RatePlan[] */
    public $plans;
    /** @var Tax[] */
    public $taxes;
    /** @var array<int,array<string,int>> Room id => night => rooms available. */
    public $availability;
    /** @var ExtraService[] */
    public $extras;
    /** @var array<int,\DevCarl\Extensions\Multiresorts\Pricing\Activity> Activities of the hotel, by id. */
    public $activities;
    /** @var array<int,array<string,int>> Activity id => "Y-m-d H:i" => participants booked. */
    public $activitiesBooked;
    /** @var int|null Days of free cancellation of the standard rate of the hotel (StandardTerms), null for none. */
    public $standardCancellationDays = null;

    /**
     * @param ExtraService[] $extras Services of the hotel.
     * @param array<int,\DevCarl\Extensions\Multiresorts\Pricing\Activity> $activities
     * @param array<int,array<string,int>> $activitiesBooked
     */
    public function __construct(int $hotelId, array $rooms, array $rates, array $restrictions, array $plans, array $taxes, array $availability, array $extras = [], array $activities = [], array $activitiesBooked = [])
    {
        $this->extras = $extras;
        $this->activities = $activities;
        $this->activitiesBooked = $activitiesBooked;
        $this->hotelId = $hotelId;
        $this->rooms = $rooms;
        $this->rates = $rates;
        $this->restrictions = $restrictions;
        $this->plans = $plans;
        $this->taxes = $taxes;
        $this->availability = $availability;
    }
}
