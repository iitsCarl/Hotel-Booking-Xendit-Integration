<?php

namespace DevCarl\Extensions\Multiresorts\Booking;

/**
 * Whether guests can ask a hotel for a stay it cannot sell (every room taken,
 * or not for sale yet): the setting of the hotel, "1" or "0", else that of
 * the site.
 */
final class RequestPolicy
{
    /**
     * @param mixed $own Value of the column availability_requests of the hotel.
     */
    public static function allowed($own, bool $site): bool
    {
        $own = is_scalar($own) ? trim((string) $own) : '';

        return $own === '' ? $site : $own === '1';
    }
}
