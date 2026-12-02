<?php

namespace DevCarl\Extensions\Multiresorts\Booking;

use DevCarl\Extensions\Multiresorts\ViewHelper;

/**
 * Summary of the rooms chosen on a hotel page, shown beside the rooms and
 * sent again after each change: price of each room, total with taxes and
 * fees, guests left without a room. Amounts are escaped HTML, texts plain.
 */
final class SelectionSummary
{
    /**
     * @param array{units:array<int,array{room:int,plan:int,adults:int,ages:int[]}>,quote:CartQuote} $priced
     */
    public static function build(array $priced, SearchRequest $search): array
    {
        $units = [];
        foreach ($priced['units'] as $index => $unit) {
            $line = $priced['quote']->lines[$index] ?? null;
            $units[] = [
                'room' => $unit['room'],
                'plan' => $unit['plan'],
                'adults' => $unit['adults'],
                'ages' => $unit['ages'],
                'price' => $line !== null && $line->offer !== null ? ViewHelper::cents($line->offer->total) : '',
                'error' => $line !== null && $line->error !== null ? ViewHelper::text($line->error, ViewHelper::text('MR_UNAVAILABLE_DATES', 'Not available on these dates')) : null
            ];
        }

        $quote = $priced['quote'];
        $unplaced = RoomSelection::unplaced($priced['units'], $search->adults, $search->childrenAges);
        $count = count($priced['units']);
        $taxes = [];
        foreach ($quote->taxes as $taxLine) {
            $taxes[] = [
                'label' => $taxLine['tax']->isIncluded()
                    ? sprintf(ViewHelper::text('MR_TAX_INCLUDED', '%s included'), $taxLine['tax']->name)
                    : $taxLine['tax']->name,
                'amount' => ViewHelper::cents($taxLine['amount']),
                'included' => $taxLine['tax']->isIncluded()
            ];
        }

        return [
            'units' => $units,
            'count' => $count,
            'rooms' => sprintf($count > 1 ? ViewHelper::text('MR_N_ROOMS', '%d rooms') : ViewHelper::text('MR_N_ROOM', '%d room'), $count),
            'guests' => self::guests(
                array_sum(array_column($priced['units'], 'adults')),
                array_sum(array_map('count', array_column($priced['units'], 'ages')))
            ),
            'total' => ViewHelper::cents($quote->total),
            'taxes' => $taxes,
            'bookable' => $quote->isBookable(),
            'unplaced' => $unplaced['adults'] + $unplaced['children'] > 0
                ? sprintf(ViewHelper::text('MR_UNPLACED', '%s without a room: add a room or change the guests of the rooms.'), self::guests($unplaced['adults'], $unplaced['children']))
                : ''
        ];
    }

    /**
     * "2 adults, 1 child".
     */
    public static function guests(int $adults, int $children): string
    {
        $parts = [];
        if ($adults > 0) {
            $parts[] = sprintf($adults > 1 ? ViewHelper::text('MR_N_ADULTS', '%d adults') : ViewHelper::text('MR_N_ADULT', '%d adult'), $adults);
        }
        if ($children > 0) {
            $parts[] = sprintf($children > 1 ? ViewHelper::text('MR_N_CHILDREN', '%d children') : ViewHelper::text('MR_N_CHILD', '%d child'), $children);
        }

        return implode(', ', $parts);
    }
}
