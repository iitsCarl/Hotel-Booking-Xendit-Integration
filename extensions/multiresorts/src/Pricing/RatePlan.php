<?php

namespace DevCarl\Extensions\Multiresorts\Pricing;

/**
 * Offer derived from the room prices: a percentage or an amount per night or
 * per guest and night added to (or removed from) every night, with its own
 * booking conditions (length of stay, days before arrival, dates of the stay
 * and of the booking for a promotion) and policies. An offer with stay dates
 * changes the nights within them only, as the booking platforms do: a stay
 * from the 29th of July to the 2nd of August pays the summer promotion on its
 * three nights of July, and the price of the room on the 1st of August.
 */
final class RatePlan
{
    public const PERCENT = 'percent';
    public const PER_NIGHT = 'night';
    public const PER_GUEST_NIGHT = 'person_night';

    public const MEAL_PLANS = ['none', 'breakfast', 'half_board', 'full_board', 'all_inclusive'];

    /** @var int 0 for the standard offer. */
    public $id;
    /** @var string */
    public $title;
    /** @var string */
    public $description;
    /** @var int[] Rooms concerned, every room of the hotel when empty. */
    public $roomIds;
    /** @var string */
    public $adjustmentType;
    /** @var float Percentage, or amount in cents; negative for a discount. */
    public $adjustment;
    /** @var int|null */
    public $minNights;
    /** @var int|null */
    public $maxNights;
    /** @var int|null Minimum days between booking and arrival (early booking). */
    public $minAdvance;
    /** @var int|null Maximum days between booking and arrival (last minute). */
    public $maxAdvance;
    /** @var string */
    public $mealPlan;
    /** @var bool */
    public $refundable;
    /** @var int|null Free cancellation until this many days before arrival. */
    public $freeCancellationDays;
    /** @var string|null First night the offer applies to (Y-m-d); the nights before keep the price of the room. */
    public $stayFrom;
    /** @var string|null Last night the offer applies to (Y-m-d). */
    public $stayUntil;
    /** @var string|null First day the offer can be booked (Y-m-d). */
    public $bookFrom;
    /** @var string|null Last day the offer can be booked (Y-m-d). */
    public $bookUntil;

    /**
     * @param int[] $roomIds
     */
    public function __construct(
        int $id,
        string $title,
        array $roomIds = [],
        string $adjustmentType = self::PERCENT,
        float $adjustment = 0.0,
        ?int $minNights = null,
        ?int $maxNights = null,
        ?int $minAdvance = null,
        ?int $maxAdvance = null,
        string $mealPlan = 'none',
        bool $refundable = true,
        ?int $freeCancellationDays = null,
        string $description = '',
        ?string $stayFrom = null,
        ?string $stayUntil = null,
        ?string $bookFrom = null,
        ?string $bookUntil = null
    ) {
        $this->id = $id;
        $this->title = $title;
        $this->description = $description;
        $this->roomIds = array_values(array_filter($roomIds, static function ($id) {
            return is_int($id) && $id > 0;
        }));
        $this->adjustmentType = in_array($adjustmentType, [self::PERCENT, self::PER_NIGHT, self::PER_GUEST_NIGHT], true)
            ? $adjustmentType
            : self::PERCENT;
        $this->adjustment = $adjustmentType === self::PERCENT ? max(-100.0, $adjustment) : $adjustment;
        $this->minNights = $minNights !== null && $minNights > 0 ? $minNights : null;
        $this->maxNights = $maxNights !== null && $maxNights > 0 ? $maxNights : null;
        $this->minAdvance = $minAdvance !== null && $minAdvance >= 0 ? $minAdvance : null;
        $this->maxAdvance = $maxAdvance !== null && $maxAdvance >= 0 ? $maxAdvance : null;
        $this->mealPlan = in_array($mealPlan, self::MEAL_PLANS, true) ? $mealPlan : 'none';
        $this->refundable = $refundable;
        $this->freeCancellationDays = $refundable && $freeCancellationDays !== null && $freeCancellationDays >= 0 ? $freeCancellationDays : null;
        $date = static function (?string $value): ?string {
            return $value !== null && Stay::isDate($value) ? $value : null;
        };
        $this->stayFrom = $date($stayFrom);
        $this->stayUntil = $date($stayUntil);
        $this->bookFrom = $date($bookFrom);
        $this->bookUntil = $date($bookUntil);
    }

    /**
     * Offer at the room prices, without adjustment nor condition but the free
     * cancellation of the hotel, if it promises one (StandardTerms).
     */
    public static function standard(string $title, ?int $freeCancellationDays = null): self
    {
        return new self(0, $title, [], self::PERCENT, 0.0, null, null, null, null, 'none', true, $freeCancellationDays);
    }

    public function isStandard(): bool
    {
        return $this->id === 0;
    }

    public function appliesTo(int $roomId): bool
    {
        return $this->roomIds === [] || in_array($roomId, $this->roomIds, true);
    }

    /**
     * Whether a night (Y-m-d) is within the stay dates of the offer.
     */
    public function coversNight(string $night): bool
    {
        return ($this->stayFrom === null || $night >= $this->stayFrom) && ($this->stayUntil === null || $night <= $this->stayUntil);
    }

    public function adjustNight(int $price, int $guests): int
    {
        switch ($this->adjustmentType) {
            case self::PER_NIGHT:
                $price += (int) round($this->adjustment);
                break;
            case self::PER_GUEST_NIGHT:
                $price += (int) round($this->adjustment) * $guests;
                break;
            default:
                $price = (int) round($price * (1 + $this->adjustment / 100));
        }

        return max(0, $price);
    }

    /**
     * @return string[] Unmet conditions: min_nights, max_nights, min_advance,
     *         max_advance, stay_dates (no night within the dates of the
     *         offer), booking_dates (booked outside its dates).
     */
    public function unmetConditions(Stay $stay): array
    {
        $unmet = [];
        if ($this->minNights !== null && $stay->nightCount() < $this->minNights) {
            $unmet[] = 'min_nights';
        }
        if ($this->maxNights !== null && $stay->nightCount() > $this->maxNights) {
            $unmet[] = 'max_nights';
        }
        if ($this->minAdvance !== null && $stay->advanceDays() < $this->minAdvance) {
            $unmet[] = 'min_advance';
        }
        if ($this->maxAdvance !== null && $stay->advanceDays() > $this->maxAdvance) {
            $unmet[] = 'max_advance';
        }
        if ($stay->nights() !== [] && array_filter($stay->nights(), [$this, 'coversNight']) === []) {
            $unmet[] = 'stay_dates';
        }
        if (($this->bookFrom !== null && $stay->bookingDate < $this->bookFrom) || ($this->bookUntil !== null && $stay->bookingDate > $this->bookUntil)) {
            $unmet[] = 'booking_dates';
        }

        return $unmet;
    }
}
