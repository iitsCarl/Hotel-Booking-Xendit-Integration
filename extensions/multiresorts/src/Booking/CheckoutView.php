<?php

namespace DevCarl\Extensions\Multiresorts\Booking;

use DevCarl\Extensions\Multiresorts\Pricing\Stay;
use DevCarl\Extensions\Multiresorts\Repositories\ActivityRepository;
use DevCarl\Extensions\Multiresorts\Repositories\CatalogRepository;
use DevCarl\Extensions\Multiresorts\Repositories\PricingRepository;
use DevCarl\Extensions\Multiresorts\Settings;
use DevCarl\Extensions\Multiresorts\ViewHelper;

/**
 * Values of the booking form: the rooms chosen and their current prices, the
 * services offered, the payment methods with what each one asks now. Shared
 * by the booking page and by the parts rendered again when the guest
 * changes the services. Activities booked alone come without services, and
 * only with the other activities that may be booked alone.
 */
final class CheckoutView
{
    /**
     * @param string $payment Payment method chosen, kept when offered.
     * @return array<string,mixed> View variables.
     */
    public static function data($db, Cart $cart, string $payment = ''): array
    {
        $lang = (int) PMS_LANG_ID;
        $catalog = new CatalogRepository($db);
        $hotel = $cart->isEmpty() ? null : $catalog->findHotelById($cart->hotelId());
        if ($hotel === null && !$cart->isEmpty()) {
            $cart->clear();
        }
        $quote = $hotel !== null
            ? (new BookingService($db, $lang))->quote($cart, Stay::today(), ViewHelper::text('MR_STANDARD_RATE', 'Standard rate'))
            : new CartQuote([]);

        $roomTitles = [];
        foreach ($hotel !== null ? $hotel->rooms : [] as $room) {
            $roomTitles[(int) $room->id] = (string) $room->title;
        }

        // Link back to the rooms, with the party of the rooms chosen.
        $adults = 0;
        $ages = [];
        foreach ($cart->items() as $item) {
            $adults += $item['adults'];
            $ages = array_merge($ages, $item['ages']);
        }
        $changeUrl = $hotel !== null && $hotel->path !== ''
            ? $hotel->path . '?' . SearchRequest::forStay($cart->arrival(), $cart->departure(), max(1, $adults), $ages)->queryString() . '#rooms'
            : '';
        $activityOnly = $cart->isActivityOnly();
        if ($activityOnly) {
            $changeUrl = $catalog->pageModelPath(ActivityRepository::ACTIVITIES_PAGE_MODEL);
        }

        // Services of the hotel for these rooms and nights, activities during the stay.
        $nights = [];
        $rooms = [];
        $offered = [];
        $activities = [];
        $party = ['adults' => 0, 'children' => 0];
        if ($hotel !== null) {
            for ($night = $cart->arrival(); $night < $cart->departure(); $night = Stay::addDays($night, 1)) {
                $nights[] = $night;
            }
            foreach ($quote->lines as $line) {
                if ($line->isBookable()) {
                    $rooms[] = $line->item;
                }
            }
            $pricing = new PricingRepository($db, $lang);
            $offered = $activityOnly ? [] : ExtrasCalculator::offered($pricing->services((int) $hotel->id), $nights, $rooms);
            $hotelActivities = $pricing->activities((int) $hotel->id);
            if ($activityOnly) {
                $hotelActivities = array_filter($hotelActivities, static function ($activity) {
                    return $activity->standalone;
                });
            }
            $activities = ActivitiesCalculator::offered(
                $hotelActivities,
                self::withCart($pricing->activityParticipants(array_keys($hotelActivities), $cart->arrival(), $cart->departure()), $cart),
                $cart->arrival(),
                $cart->departure()
            );
            foreach ($rooms as $room) {
                $party['adults'] += (int) $room['adults'];
                $party['children'] += count($room['ages']);
            }
            if ($activityOnly) {
                $party = ['adults' => $quote->adults(), 'children' => $quote->children()];
            }
        }

        // Payment methods of the hotel, with the amount each one asks before the arrival.
        $config = $hotel !== null ? Settings::payment($db, (int) $hotel->id) : null;
        $options = [];
        if ($config !== null) {
            $firstNight = BookingService::firstNight($quote);
            foreach ($config->methods as $method) {
                $options[$method] = $config->amountDue($method, $quote->total, $firstNight);
            }
        }

        return [
            'cart' => $cart,
            'activityOnly' => $activityOnly,
            'cartHotel' => $hotel,
            'cartQuote' => $quote,
            'roomTitles' => $roomTitles,
            'changeUrl' => $changeUrl,
            'stayLink' => $catalog->stayLink(),
            'extrasOffered' => $offered,
            'extrasChosen' => $cart->extras(),
            'extrasNights' => $nights,
            'extrasRooms' => $rooms,
            'activitiesOffered' => $activities,
            'activitiesParty' => $party,
            'checkoutUrl' => rtrim(DOCBASE, '/') . '/' . (PMS_LANG_ENABLED ? PMS_LANG_TAG . '/' : '') . 'xhr/action/mr_checkout',
            'paymentOptions' => $options,
            'paymentSelected' => isset($options[$payment]) ? $payment : (string) array_key_first($options),
            'paymentDays' => $config !== null ? $config->paymentDays : 0,
            'isRequest' => $hotel !== null && $hotel->bookingMode === BookingStatus::MODE_REQUEST
        ];
    }

    /**
     * Places of the sessions counted with those the guest already added.
     *
     * @param array<int,array<string,int>> $booked Activity id => "Y-m-d H:i" => participants.
     * @return array<int,array<string,int>>
     */
    private static function withCart(array $booked, Cart $cart): array
    {
        foreach ($cart->activities() as $item) {
            $key = $item['date'] . ' ' . $item['time'];
            $booked[(int) $item['activity']][$key] = ($booked[(int) $item['activity']][$key] ?? 0) + (int) $item['adults'] + (int) $item['children'];
        }

        return $booked;
    }
}
