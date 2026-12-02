<?php

namespace DevCarl\Extensions\Multiresorts\Pricing;

/**
 * Promo code: a percentage or an amount off the rooms (VAT included; taxes
 * and services keep their price), under conditions: hotel and rooms, dates
 * of booking and of stay, nights, amount, number of uses.
 */
final class Coupon
{
    public const PERCENT = 'percent';
    public const FIXED = 'fixed';

    /** @var int */
    public $id;
    /** @var string Upper case. */
    public $code;
    /** @var string */
    public $type;
    /** @var float Percentage, or amount in cents. */
    public $value;
    /** @var int|null Hotel of the code; null for every hotel. */
    public $hotelId;
    /** @var int[] Rooms of the code; empty for every room. */
    public $roomIds;
    /** @var string|null First and last days (Y-m-d) the code can be used to book. */
    public $validFrom;
    /** @var string|null */
    public $validUntil;
    /** @var string|null First and last nights (Y-m-d) of the stays it applies to. */
    public $stayFrom;
    /** @var string|null */
    public $stayUntil;
    /** @var int|null */
    public $minNights;
    /** @var int Smallest amount of the rooms, in cents; 0 for none. */
    public $minAmount;
    /** @var int|null Bookings allowed with the code; null for no limit. */
    public $maxUses;
    /** @var bool Once per guest (e-mail). */
    public $oncePerGuest;

    /**
     * @param int[] $roomIds
     */
    public function __construct(
        int $id,
        string $code,
        string $type,
        float $value,
        ?int $hotelId = null,
        array $roomIds = [],
        ?string $validFrom = null,
        ?string $validUntil = null,
        ?string $stayFrom = null,
        ?string $stayUntil = null,
        ?int $minNights = null,
        int $minAmount = 0,
        ?int $maxUses = null,
        bool $oncePerGuest = false
    ) {
        $this->id = $id;
        $this->code = self::normalize($code);
        $this->type = $type === self::FIXED ? self::FIXED : self::PERCENT;
        $this->value = $this->type === self::PERCENT ? max(0.0, min(100.0, $value)) : max(0.0, $value);
        $this->hotelId = $hotelId !== null && $hotelId > 0 ? $hotelId : null;
        $this->roomIds = array_values(array_unique(array_map('intval', $roomIds)));
        $this->validFrom = $validFrom;
        $this->validUntil = $validUntil;
        $this->stayFrom = $stayFrom;
        $this->stayUntil = $stayUntil;
        $this->minNights = $minNights !== null && $minNights > 0 ? $minNights : null;
        $this->minAmount = max(0, $minAmount);
        $this->maxUses = $maxUses !== null && $maxUses > 0 ? $maxUses : null;
        $this->oncePerGuest = $oncePerGuest;
    }

    /**
     * Code as typed by a guest, compared without case nor spaces.
     */
    public static function normalize(string $code): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', $code));
    }

    /**
     * Why the code does not apply to this stay (front text key), or null.
     *
     * @param string[] $nights Nights of the stay (Y-m-d).
     * @param int $amount Amount of the rooms the code applies to, in cents.
     * @param int $uses Bookings already made with the code.
     */
    public function refusal(int $hotelId, array $nights, string $today, int $amount, int $uses): ?string
    {
        if ($this->validFrom !== null && $today < $this->validFrom) {
            return 'MR_COUPON_NOT_YET';
        }
        if ($this->validUntil !== null && $today > $this->validUntil) {
            return 'MR_COUPON_EXPIRED';
        }
        if ($this->hotelId !== null && $this->hotelId !== $hotelId) {
            return 'MR_COUPON_OTHER_HOTEL';
        }
        if ($amount <= 0) {
            return 'MR_COUPON_OTHER_ROOMS';
        }
        if ($nights === [] || ($this->stayFrom !== null && $nights[0] < $this->stayFrom) || ($this->stayUntil !== null && end($nights) > $this->stayUntil)) {
            return 'MR_COUPON_STAY';
        }
        if ($this->minNights !== null && count($nights) < $this->minNights) {
            return 'MR_COUPON_MIN_NIGHTS';
        }
        if ($amount < $this->minAmount) {
            return 'MR_COUPON_MIN_AMOUNT';
        }
        if ($this->maxUses !== null && $uses >= $this->maxUses) {
            return 'MR_COUPON_USED_UP';
        }

        return null;
    }

    /**
     * Whether the code applies to a room.
     */
    public function coversRoom(int $roomId): bool
    {
        return $this->roomIds === [] || in_array($roomId, $this->roomIds, true);
    }

    /**
     * Amount off, in cents, never more than the amount it applies to.
     */
    public function discount(int $amount): int
    {
        $discount = $this->type === self::PERCENT ? (int) round($amount * $this->value / 100) : (int) round($this->value);

        return max(0, min($amount, $discount));
    }
}
