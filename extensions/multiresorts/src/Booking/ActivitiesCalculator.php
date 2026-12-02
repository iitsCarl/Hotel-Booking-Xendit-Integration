<?php

namespace DevCarl\Extensions\Multiresorts\Booking;

use DevCarl\Extensions\Multiresorts\Pricing\Activity;

/**
 * Activities chosen for a stay: the session of each, its price for the
 * participants, or why it can no longer be booked (session gone, full).
 */
final class ActivitiesCalculator
{
    /**
     * @param array<int,Activity> $activities Activities of the hotel, by id.
     * @param array<int,array<string,int>> $booked Activity id => "Y-m-d H:i" => participants booked by other guests.
     * @param array<int,array{key:string,activity:int,date:string,time:string,adults:int,children:int}> $chosen Activities of the cart.
     * @param string $from First day activities are offered (arrival).
     * @param string $to Last day activities are offered (departure).
     * @return array<int,array{item:array,activity:?Activity,slot:?array,amount:int,vat:int,error:?string}>
     */
    public static function lines(array $activities, array $booked, array $chosen, string $from, string $to): array
    {
        $lines = [];
        $taken = [];
        foreach ($chosen as $item) {
            $activity = $activities[(int) $item['activity']] ?? null;
            $slot = $activity !== null ? ($activity->slots($from, $to, $booked[$activity->id] ?? [])[$item['date'] . ' ' . $item['time']] ?? null) : null;
            $session = (int) $item['activity'] . ' ' . $item['date'] . ' ' . $item['time'];
            $people = (int) $item['adults'] + (int) $item['children'];
            $line = ['item' => $item, 'activity' => $activity, 'slot' => $slot, 'amount' => 0, 'vat' => 0, 'error' => null];
            if ($activity === null || $slot === null || $people < 1) {
                $line['error'] = 'MR_ERROR_ACTIVITY_GONE';
            } elseif ($people > $slot['left'] - ($taken[$session] ?? 0)) {
                $line['error'] = 'MR_ERROR_ACTIVITY_FULL';
            } else {
                $taken[$session] = ($taken[$session] ?? 0) + $people;
                $line['amount'] = Activity::amount($slot, (int) $item['adults'], (int) $item['children']);
                $line['vat'] = $activity->vatOf($line['amount']);
            }
            $lines[] = $line;
        }

        return $lines;
    }

    /**
     * Activities with at least one session left between the two days.
     *
     * @param array<int,Activity> $activities
     * @param array<int,array<string,int>> $booked Activity id => "Y-m-d H:i" => participants.
     * @return array<int,array{activity:Activity,slots:array}> In the order of the activities.
     */
    public static function offered(array $activities, array $booked, string $from, string $to): array
    {
        $offered = [];
        foreach ($activities as $activity) {
            $slots = array_filter($activity->slots($from, $to, $booked[$activity->id] ?? []), static function (array $slot) {
                return $slot['left'] > 0;
            });
            if ($slots !== []) {
                $offered[] = ['activity' => $activity, 'slots' => $slots];
            }
        }

        return $offered;
    }
}
