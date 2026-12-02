<?php

namespace DevCarl\Extensions\Multiresorts\Booking;

use DevCarl\Extensions\Multiresorts\Pricing\Stay;

/**
 * What the reminder of a cart left for another page tells: the rooms and
 * nights chosen (the activities, when booked alone), the total at the
 * current prices when they can still be booked, and a signature of the
 * choice, so that hiding the reminder hides it for this choice only.
 */
final class CartReminderData
{
    /**
     * @return array{rooms:int,activities:int,activityOnly:bool,nights:int,arrival:string,departure:string,bookable:bool,total:?int,signature:string}
     */
    public static function build(Cart $cart, ?CartQuote $quote): array
    {
        $items = $cart->items();
        $bookable = $quote !== null && $quote->isBookable();

        return [
            'rooms' => count($items),
            'activities' => count($cart->activities()),
            'activityOnly' => $cart->isActivityOnly(),
            'nights' => Stay::daysBetween($cart->arrival(), $cart->departure()),
            'arrival' => $cart->arrival(),
            'departure' => $cart->departure(),
            'bookable' => $bookable,
            'total' => $bookable ? $quote->total : null,
            'signature' => substr(sha1(json_encode([$cart->hotelId(), $cart->arrival(), $cart->departure(), $items, $cart->isActivityOnly() ? array_column($cart->activities(), 'key') : []]) ?: ''), 0, 16)
        ];
    }
}
