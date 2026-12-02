<?php

namespace DevCarl\Extensions\Multiresorts\Booking;

use DevCarl\Extensions\Multiresorts\Pricing\PriceCalculator;
use DevCarl\Extensions\Multiresorts\Pricing\RoomQuote;
use DevCarl\Extensions\Multiresorts\Pricing\Stay;
use DevCarl\Extensions\Multiresorts\Repositories\PricingRepository;

/**
 * Prices stays in the rooms of a hotel from the rules stored in the
 * database: a whole hotel for a search, or the lines of a booking cart.
 */
final class SearchService
{
    /** @var PricingRepository */
    private $repository;
    /** @var PriceCalculator */
    private $calculator;

    /**
     * @param \PDO $db
     * @param int $lang Language of the rate plan and tax names.
     */
    public function __construct($db, int $lang)
    {
        $this->repository = new PricingRepository($db, $lang);
        $this->calculator = new PriceCalculator();
    }

    /**
     * Pricing rules and availability of a hotel for a stay, loaded once for
     * several quotes. Departure is the day after the last night.
     */
    public function context(int $hotelId, string $arrival, string $departure): SearchContext
    {
        $rooms = $this->repository->rooms($hotelId);
        if ($rooms === []) {
            return new SearchContext($hotelId, [], [], [], [], [], []);
        }
        $lastNight = Stay::addDays($departure, -1);
        $activities = $this->repository->activities($hotelId);

        $context = new SearchContext(
            $hotelId,
            $rooms,
            $this->repository->rates($hotelId, $arrival, $lastNight),
            $this->repository->restrictions($hotelId, $arrival, $departure),
            $this->repository->ratePlans($hotelId),
            $this->repository->taxes($hotelId),
            $this->repository->availability($rooms, $arrival, $lastNight),
            $this->repository->services($hotelId),
            $activities,
            $this->repository->activityParticipants(array_keys($activities), $arrival, $departure)
        );
        $context->standardCancellationDays = $this->repository->standardCancellationDays($hotelId);

        return $context;
    }

    /**
     * @param array<int,int> $reserved Room id => rooms already taken by the visitor.
     */
    public function quoteRoom(SearchContext $context, Stay $stay, int $roomId, string $standardTitle, array $reserved = []): ?RoomQuote
    {
        $room = $context->rooms[$roomId] ?? null;
        if ($room === null) {
            return null;
        }
        $availability = $context->availability[$roomId] ?? [];
        $taken = max(0, (int) ($reserved[$roomId] ?? 0));
        if ($taken > 0) {
            foreach ($stay->nights() as $night) {
                $availability[$night] = max(0, ($availability[$night] ?? $room->stock) - $taken);
            }
        }

        return $this->calculator->quote(
            $stay,
            $room,
            array_values(array_filter($context->rates, static function ($rate) use ($roomId) {
                return $rate->roomId === $roomId;
            })),
            $context->restrictions,
            $context->plans,
            $context->taxes,
            $availability,
            $standardTitle,
            $context->standardCancellationDays
        );
    }

    /**
     * @param array<int,int> $reserved Room id => rooms already taken by the visitor.
     * @return array<int,RoomQuote> Room id => quote, in the room order of the hotel.
     */
    public function quoteHotel(Stay $stay, int $hotelId, string $standardTitle, array $reserved = []): array
    {
        $context = $this->context($hotelId, $stay->arrival, $stay->departure);
        $quotes = [];
        foreach (array_keys($context->rooms) as $roomId) {
            $quotes[$roomId] = $this->quoteRoom($context, $stay, $roomId, $standardTitle, $reserved);
        }

        return $quotes;
    }

    /**
     * Price the lines of a booking cart, each line using the rooms left by
     * the previous ones, then the services: the mandatory ones and those the
     * guest chose.
     */
    public function quoteCart(Cart $cart, string $today, string $standardTitle, ?SearchContext $context = null): CartQuote
    {
        if ($cart->isEmpty()) {
            return new CartQuote([]);
        }
        if ($cart->isActivityOnly()) {
            return $this->quoteActivities($cart, $today);
        }

        if ($context === null || $context->hotelId !== $cart->hotelId()) {
            $context = $this->context($cart->hotelId(), $cart->arrival(), $cart->departure());
        }
        $taken = [];
        $lines = [];
        foreach ($cart->items() as $item) {
            try {
                $stay = Stay::create($cart->arrival(), $cart->departure(), $item['adults'], $item['ages'], $today);
            } catch (\InvalidArgumentException $exception) {
                $lines[] = new CartLine($item, null, null, 'MR_ERROR_SEARCH_PAST');
                continue;
            }

            $quote = $this->quoteRoom($context, $stay, $item['room'], $standardTitle, $taken);
            $offer = null;
            foreach ($quote !== null ? $quote->offers : [] as $candidate) {
                if ($candidate->plan->id === $item['plan']) {
                    $offer = $candidate;
                    break;
                }
            }

            $error = null;
            if ($quote === null) {
                $error = 'MR_ERROR_ROOM_GONE';
            } elseif ($offer === null || !$offer->available) {
                $reasons = $offer !== null ? $offer->reasons : $quote->reasons;
                $error = $reasons !== [] ? CartLine::reasonKey($reasons[0]) : 'MR_ERROR_OFFER_GONE';
            } else {
                $taken[$item['room']] = ($taken[$item['room']] ?? 0) + 1;
            }
            $lines[] = new CartLine($item, $quote, $error === null ? $offer : null, $error);
        }

        $rooms = [];
        foreach ($lines as $line) {
            if ($line->isBookable()) {
                $rooms[] = $line->item;
            }
        }
        $nights = [];
        for ($night = $cart->arrival(); $night < $cart->departure(); $night = Stay::addDays($night, 1)) {
            $nights[] = $night;
        }

        // Promo code, on the rooms it covers.
        $coupon = null;
        $couponError = null;
        if ($cart->coupon() !== '') {
            $code = $this->repository->coupon($cart->coupon());
            $amount = 0;
            foreach ($lines as $line) {
                if ($line->isBookable() && $code !== null && $code->coversRoom((int) $line->item['room'])) {
                    $amount += $line->offer->roomAmount;
                }
            }
            $couponError = $code === null
                ? 'MR_COUPON_UNKNOWN'
                : $code->refusal($cart->hotelId(), $nights, $today, $amount, $this->repository->couponUses($code->id));
            if ($couponError === null) {
                $coupon = ['coupon' => $code, 'amount' => $code->discount($amount)];
            }
        }

        $quote = new CartQuote(
            $lines,
            ExtrasCalculator::lines($context->extras, $nights, $rooms, $cart->extras()),
            $coupon,
            ActivitiesCalculator::lines($context->activities, $context->activitiesBooked, $cart->activities(), $cart->arrival(), $cart->departure())
        );
        $quote->couponError = $couponError;

        return $quote;
    }

    /**
     * Activities booked alone: those of the hotel that may be, at their
     * sessions still to come, with the places left.
     */
    private function quoteActivities(Cart $cart, string $today): CartQuote
    {
        $activities = array_filter($this->repository->activities($cart->hotelId()), static function ($activity) {
            return $activity->standalone;
        });
        $from = max($today, $cart->arrival());
        $booked = $this->repository->activityParticipants(array_keys($activities), $from, $cart->departure());

        return new CartQuote([], [], null, ActivitiesCalculator::lines($activities, $booked, $cart->activities(), $from, $cart->departure()), true);
    }
}
