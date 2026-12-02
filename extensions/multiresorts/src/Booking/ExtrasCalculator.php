<?php

namespace DevCarl\Extensions\Multiresorts\Booking;

use DevCarl\Extensions\Multiresorts\Pricing\ExtraService;

/**
 * Services of a stay: the mandatory ones, always counted, and those the
 * guest chose, with their quantity, price and VAT.
 */
final class ExtrasCalculator
{
    /**
     * @param ExtraService[] $services Services of the hotel.
     * @param string[] $nights Nights of the stay (Y-m-d).
     * @param array<int,array{room:int,adults:int,ages:int[]}> $rooms Rooms booked, with their guests.
     * @param array<int,int> $chosen Service id => quantity chosen by the guest.
     * @return array<int,array{service:ExtraService,quantity:int,amount:int,vat:int}> Service id => line, in the order of the services.
     */
    public static function lines(array $services, array $nights, array $rooms, array $chosen): array
    {
        $lines = [];
        foreach ($services as $service) {
            if (!$service->isOffered($nights, $rooms)) {
                continue;
            }
            $quantity = $service->mandatory ? 1 : max(0, min($service->maxQuantity, (int) ($chosen[$service->id] ?? 0)));
            if ($quantity === 0) {
                continue;
            }
            $amount = $service->amount($nights, $rooms, $quantity);
            $lines[$service->id] = ['service' => $service, 'quantity' => $quantity, 'amount' => $amount, 'vat' => $service->vatOf($amount)];
        }

        return $lines;
    }

    /**
     * Services the guest may add to this stay, the mandatory ones first.
     *
     * @param ExtraService[] $services
     * @param string[] $nights
     * @param array<int,array{room:int,adults:int,ages:int[]}> $rooms
     * @return ExtraService[]
     */
    public static function offered(array $services, array $nights, array $rooms): array
    {
        $offered = array_values(array_filter($services, static function (ExtraService $service) use ($nights, $rooms) {
            return $service->isOffered($nights, $rooms);
        }));
        usort($offered, static function (ExtraService $a, ExtraService $b) {
            return (int) $b->mandatory <=> (int) $a->mandatory;
        });

        return $offered;
    }
}
