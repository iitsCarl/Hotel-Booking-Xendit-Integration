<?php

namespace DevCarl\Extensions\Multiresorts\Pricing;

/**
 * Price of a stay in a room for one rate plan. Amounts are in cents; the room
 * amount includes VAT, the total adds the other taxes and fees.
 */
final class Offer
{
    /** @var RatePlan */
    public $plan;
    /** @var bool */
    public $available;
    /** @var string[] Reasons why the offer cannot be booked. */
    public $reasons;
    /** @var array<string,int> Night (Y-m-d) => price. */
    public $nights;
    /** @var int */
    public $roomAmount;
    /** @var array<int,array{tax:Tax,amount:int}> */
    public $taxes;
    /** @var int VAT included in the room amount. */
    public $vatAmount;
    /** @var int */
    public $total;

    /**
     * @param string[] $reasons
     * @param array<string,int> $nights
     * @param array<int,array{tax:Tax,amount:int}> $taxes
     */
    public function __construct(RatePlan $plan, array $reasons, array $nights, array $taxes)
    {
        $this->plan = $plan;
        $this->reasons = $reasons;
        $this->available = $reasons === [];
        $this->nights = $nights;
        $this->roomAmount = array_sum($nights);
        $this->taxes = $taxes;
        $this->vatAmount = 0;
        $this->total = $this->roomAmount;
        foreach ($taxes as $line) {
            if ($line['tax']->isIncluded()) {
                $this->vatAmount += $line['amount'];
            } else {
                $this->total += $line['amount'];
            }
        }
    }
}
