<?php

namespace DevCarl\Extensions\Multiresorts\Pricing;

/**
 * Prices a stay in a room type, without any database access.
 *
 * - Each night takes the most specific rate covering it (shortest period,
 *   then the most recent rate).
 * - The room must fit the guests, be available and priced on every night,
 *   and meet the restrictions of the hotel.
 * - The standard offer uses the room prices; each rate plan adjusts them and
 *   adds its own conditions.
 * - VAT is included in the prices; other taxes and fees are added to the total.
 */
final class PriceCalculator
{
    /**
     * @param Rate[] $rates Rates of the room.
     * @param Restriction[] $restrictions Restrictions of the hotel.
     * @param RatePlan[] $plans Rate plans of the hotel, the standard offer excluded.
     * @param Tax[] $taxes Taxes and fees of the hotel.
     * @param array<string,int> $availableUnits Night => rooms still available, the stock when missing.
     */
    public function quote(
        Stay $stay,
        RoomSpec $room,
        array $rates,
        array $restrictions,
        array $plans,
        array $taxes,
        array $availableUnits,
        string $standardTitle = 'Standard rate',
        ?int $standardCancellationDays = null
    ): RoomQuote {
        $reasons = [];

        if (
            $stay->adults > $room->maxAdults
            || $stay->childCount() > $room->maxChildren
            || $stay->guestCount() > $room->maxPeople
            || $stay->guestCount() < $room->minPeople
        ) {
            $reasons[] = RoomQuote::OCCUPANCY;
        }

        $units = $room->stock;
        $basePrices = [];
        foreach ($stay->nights() as $night) {
            $units = min($units, $availableUnits[$night] ?? $room->stock);
            $rate = $this->rateFor($night, $room->id, $rates);
            if ($rate === null) {
                $reasons[] = RoomQuote::NO_RATE;
                continue;
            }
            $basePrices[$night] = $rate->nightPrice($night, $stay->adults, $stay->childrenAges);
        }
        if ($units < 1) {
            $reasons[] = RoomQuote::SOLD_OUT;
        }

        [$restrictionReasons, $minStay, $maxStay] = $this->checkRestrictions($stay, $room->id, $restrictions);
        $reasons = array_merge($reasons, $restrictionReasons);

        $offers = [];
        if (!in_array(RoomQuote::NO_RATE, $reasons, true)) {
            $candidates = array_merge([RatePlan::standard($standardTitle, $standardCancellationDays)], array_filter($plans, static function (RatePlan $plan) use ($room) {
                return $plan->appliesTo($room->id);
            }));
            foreach ($candidates as $plan) {
                $nights = [];
                foreach ($basePrices as $night => $price) {
                    // Outside the stay dates of a promotion, a night keeps the price of the room.
                    $nights[$night] = $plan->isStandard() || !$plan->coversNight($night) ? $price : $plan->adjustNight($price, $stay->guestCount());
                }
                $roomAmount = array_sum($nights);
                $lines = [];
                foreach ($taxes as $tax) {
                    $amount = $tax->amount($roomAmount, $stay);
                    if ($amount > 0) {
                        $lines[] = ['tax' => $tax, 'amount' => $amount];
                    }
                }
                $offers[] = new Offer($plan, array_merge($reasons, $plan->unmetConditions($stay)), $nights, $lines);
            }
        }

        return new RoomQuote($room, $reasons, $minStay, $maxStay, $units, $offers);
    }

    /**
     * @param Rate[] $rates
     */
    public function rateFor(string $night, int $roomId, array $rates): ?Rate
    {
        $selected = null;
        foreach ($rates as $rate) {
            if ($rate->roomId !== $roomId || !$rate->covers($night)) {
                continue;
            }
            if (
                $selected === null
                || $rate->length() < $selected->length()
                || ($rate->length() === $selected->length() && $rate->id > $selected->id)
            ) {
                $selected = $rate;
            }
        }

        return $selected;
    }

    /**
     * Rules in force for a room on a date, each taken from the most specific
     * restriction setting it.
     *
     * @param Restriction[] $restrictions
     * @return array{min_stay:?int,max_stay:?int,closed_arrival:bool,closed_departure:bool,stop_sell:bool}
     *         Minimum and maximum stays for arrivals on the date (null when
     *         none), whether guests can arrive or leave that day, and whether
     *         the night is closed to sale.
     */
    public function rulesAt(string $date, int $roomId, array $restrictions): array
    {
        $weekday = Stay::weekday($date);
        $minStay = $this->resolve($date, $roomId, $restrictions, 'minStay');
        $maxStay = $this->resolve($date, $roomId, $restrictions, 'maxStay');

        return [
            'min_stay' => $minStay !== null && $minStay > 1 ? $minStay : null,
            'max_stay' => $maxStay !== null && $maxStay > 0 ? $maxStay : null,
            'closed_arrival' => in_array($weekday, $this->resolve($date, $roomId, $restrictions, 'closedArrival') ?? [], true),
            'closed_departure' => in_array($weekday, $this->resolve($date, $roomId, $restrictions, 'closedDeparture') ?? [], true),
            'stop_sell' => $this->resolve($date, $roomId, $restrictions, 'stopSell') === true
        ];
    }

    /**
     * @param Restriction[] $restrictions
     * @return array{0:string[],1:?int,2:?int} Reasons, minimum and maximum stay.
     */
    private function checkRestrictions(Stay $stay, int $roomId, array $restrictions): array
    {
        $reasons = [];
        foreach ($stay->nights() as $night) {
            if ($this->rulesAt($night, $roomId, $restrictions)['stop_sell']) {
                $reasons[] = RoomQuote::STOP_SELL;
                break;
            }
        }

        $arrival = $this->rulesAt($stay->arrival, $roomId, $restrictions);
        if ($arrival['closed_arrival']) {
            $reasons[] = RoomQuote::CLOSED_ARRIVAL;
        }
        if ($this->rulesAt($stay->departure, $roomId, $restrictions)['closed_departure']) {
            $reasons[] = RoomQuote::CLOSED_DEPARTURE;
        }
        if ($arrival['min_stay'] !== null && $stay->nightCount() < $arrival['min_stay']) {
            $reasons[] = RoomQuote::MIN_STAY;
        }
        if ($arrival['max_stay'] !== null && $stay->nightCount() > $arrival['max_stay']) {
            $reasons[] = RoomQuote::MAX_STAY;
        }

        return [$reasons, $arrival['min_stay'], $arrival['max_stay']];
    }

    /**
     * Value of a rule from the most specific restriction setting it, or null.
     *
     * @param Restriction[] $restrictions
     * @return mixed
     */
    private function resolve(string $date, int $roomId, array $restrictions, string $rule)
    {
        $selected = null;
        foreach ($restrictions as $restriction) {
            if (
                $restriction->{$rule} !== null
                && $restriction->appliesTo($roomId)
                && $restriction->covers($date)
                && ($selected === null || $restriction->isMoreSpecificThan($selected))
            ) {
                $selected = $restriction;
            }
        }

        return $selected !== null ? $selected->{$rule} : null;
    }
}
