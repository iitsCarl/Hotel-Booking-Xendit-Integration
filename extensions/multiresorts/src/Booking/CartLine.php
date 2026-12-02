<?php

namespace DevCarl\Extensions\Multiresorts\Booking;

use DevCarl\Extensions\Multiresorts\Pricing\Offer;
use DevCarl\Extensions\Multiresorts\Pricing\RoomQuote;

/**
 * Line of a priced cart: the room chosen, its current offer, or the reason
 * why it can no longer be booked (front text key).
 */
final class CartLine
{
    /** @var array{key:string,room:int,plan:int,adults:int,ages:int[]} */
    public $item;
    /** @var RoomQuote|null */
    public $quote;
    /** @var Offer|null */
    public $offer;
    /** @var string|null */
    public $error;

    public function __construct(array $item, ?RoomQuote $quote, ?Offer $offer, ?string $error)
    {
        $this->item = $item;
        $this->quote = $quote;
        $this->offer = $offer;
        $this->error = $error;
    }

    public function isBookable(): bool
    {
        return $this->error === null && $this->offer !== null;
    }

    /**
     * Front text key explaining why a room or an offer cannot be booked.
     */
    public static function reasonKey(string $reason): string
    {
        return 'MR_REASON_' . strtoupper((string) preg_replace('/[^a-z_]/', '', $reason));
    }
}
