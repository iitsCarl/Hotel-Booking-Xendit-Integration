<?php

namespace DevCarl\Extensions\Multiresorts\Booking;

use DevCarl\Extensions\Multiresorts\Pricing\AvailabilityCalendar;
use DevCarl\Extensions\Multiresorts\Pricing\RoomQuote;
use DevCarl\Extensions\Multiresorts\Pricing\RoomSpec;
use DevCarl\Extensions\Multiresorts\Pricing\Stay;

/**
 * Room choice on a hotel page: the room types quoted for the searched party,
 * the rooms suggested, and the price of the rooms chosen.
 */
final class SelectionService
{
    /** @var SearchService */
    private $search;

    public function __construct($db, int $lang)
    {
        $this->search = new SearchService($db, $lang);
    }

    public function context(int $hotelId, SearchRequest $search): SearchContext
    {
        return $this->search->context($hotelId, $search->arrival, $search->departure);
    }

    /**
     * Room types quoted for the part of the party each can host: those
     * hosting everyone first, then the others, each group by price, and the
     * rooms that cannot be booked last.
     *
     * @return array<int,array{room:RoomSpec,quote:RoomQuote,fit:array{adults:int,ages:int[]},hostsAll:bool}> Room id => row.
     */
    public function rooms(SearchContext $context, SearchRequest $search, string $today, string $standardTitle): array
    {
        $rows = [];
        $position = 0;
        foreach ($context->rooms as $roomId => $room) {
            $fit = RoomSelection::fit($room, $search->adults, $search->childrenAges);
            if ($fit['adults'] < 1) {
                $fit = ['adults' => 1, 'ages' => []];
            }
            $quote = $this->search->quoteRoom(
                $context,
                Stay::create($search->arrival, $search->departure, $fit['adults'], $fit['ages'], $today),
                $roomId,
                $standardTitle
            );
            $best = $quote->bestOffer();
            $rows[$roomId] = [
                'room' => $room,
                'quote' => $quote,
                'fit' => $fit,
                'hostsAll' => RoomSelection::hostsAll($room, $search->adults, $search->childrenAges),
                'order' => [$best === null ? 2 : (RoomSelection::hostsAll($room, $search->adults, $search->childrenAges) ? 0 : 1), $best !== null ? $best->total : 0, $position++]
            ];
        }
        uasort($rows, static function (array $a, array $b) {
            return $a['order'] <=> $b['order'];
        });

        return array_map(static function (array $row) {
            unset($row['order']);
            return $row;
        }, $rows);
    }

    /**
     * Rooms suggested before the visitor chooses (see RoomSelection::suggest()).
     *
     * @param array<int,array{room:RoomSpec,quote:RoomQuote}> $rooms As returned by rooms().
     * @return array<int,array{room:int,plan:int,adults:int,ages:int[]}>
     */
    public function suggest(array $rooms, SearchRequest $search): array
    {
        $candidates = [];
        foreach ($rooms as $row) {
            $best = $row['quote']->isAvailable() ? $row['quote']->bestOffer() : null;
            if ($best !== null) {
                $candidates[] = ['room' => $row['room'], 'plan' => $best->plan->id, 'units' => $row['quote']->availableUnits];
            }
        }

        return RoomSelection::suggest($candidates, $search->adults, $search->childrenAges);
    }

    /**
     * Prices of the rooms chosen, each with its guests; a room left without
     * guests gets the part of the party not placed yet.
     *
     * @param array<int,array{room:int,plan:int,adults:?int,ages:?array}> $units
     * @return array{units:array<int,array{room:int,plan:int,adults:int,ages:int[]}>,quote:CartQuote}
     */
    public function price(SearchContext $context, SearchRequest $search, array $units, string $today, string $standardTitle): array
    {
        $units = RoomSelection::assignGuests(array_slice($units, 0, RoomSelection::MAX_UNITS), $context->rooms, $search->adults, $search->childrenAges);
        if ($units === []) {
            return ['units' => [], 'quote' => new CartQuote([])];
        }
        $storage = [];
        $cart = new Cart($storage, time());
        $cart->replace($context->hotelId, $search->arrival, $search->departure, $units, time());

        return ['units' => $units, 'quote' => $this->search->quoteCart($cart, $today, $standardTitle, $context)];
    }

    /**
     * Best choice of a hotel for a search, for the hotels list: the rooms
     * suggested and their price, or null when the hotel cannot host the party.
     *
     * @return array{units:array,quote:CartQuote}|null
     */
    public function best(int $hotelId, SearchRequest $search, string $today, string $standardTitle): ?array
    {
        return $this->bestIn($this->context($hotelId, $search), $search, $today, $standardTitle);
    }

    /**
     * Same as best(), with a context already loaded for dates covering the stay.
     *
     * @return array{units:array,quote:CartQuote}|null
     */
    public function bestIn(SearchContext $context, SearchRequest $search, string $today, string $standardTitle): ?array
    {
        if ($context->rooms === []) {
            return null;
        }
        $units = $this->suggest($this->rooms($context, $search, $today, $standardTitle), $search);
        $unplaced = RoomSelection::unplaced($units, $search->adults, $search->childrenAges);
        if ($units === [] || $unplaced['adults'] > 0 || $unplaced['children'] > 0) {
            return null;
        }
        $priced = $this->price($context, $search, $units, $today, $standardTitle);

        return $priced['quote']->isBookable() ? $priced : null;
    }

    /**
     * Stays of the same length for the same party, a few days before or after
     * a stay that cannot be booked, the closest first, with their price.
     *
     * @return array<int,array{search:SearchRequest,total:int,rooms:int}>
     */
    public function alternatives(int $hotelId, SearchRequest $search, string $today, string $standardTitle, int $limit = 3): array
    {
        $nights = $search->nights();
        $arrivals = AlternativeStays::arrivals($search->arrival, $today);
        if ($nights < 1 || $arrivals === []) {
            return [];
        }
        $from = min($arrivals);
        $to = Stay::addDays(max($arrivals), $nights);
        $context = $this->search->context($hotelId, $from, $to);
        if ($context->rooms === []) {
            return [];
        }
        $states = AvailabilityCalendar::nights($context->rooms, $context->availability, $context->rates, $context->restrictions, $from, Stay::addDays($to, -1));

        $found = [];
        foreach ($arrivals as $arrival) {
            $departure = Stay::addDays($arrival, $nights);
            // A full night rules the stay out without pricing it.
            if (!AvailabilityCalendar::stayOpen($states, $arrival, $departure)) {
                continue;
            }
            $stay = SearchRequest::forStay($arrival, $departure, $search->adults, $search->childrenAges);
            $best = $this->bestIn($context, $stay, $today, $standardTitle);
            if ($best !== null) {
                $found[] = ['search' => $stay, 'total' => $best['quote']->total, 'rooms' => count($best['units'])];
                if (count($found) >= $limit) {
                    break;
                }
            }
        }
        usort($found, static function (array $a, array $b): int {
            return $a['search']->arrival <=> $b['search']->arrival;
        });

        return $found;
    }

    /**
     * State of the nights of a hotel from $from to $to included (see
     * AvailabilityCalendar).
     *
     * @return array<string,string>
     */
    public function calendar(int $hotelId, string $from, string $to): array
    {
        $context = $this->search->context($hotelId, $from, Stay::addDays($to, 1));

        return $context->rooms === [] ? [] : AvailabilityCalendar::nights($context->rooms, $context->availability, $context->rates, $context->restrictions, $from, $to);
    }
}
