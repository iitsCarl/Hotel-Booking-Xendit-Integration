<?php

namespace DevCarl\Extensions\Multiresorts\Booking;

use DevCarl\Extensions\Multiresorts\Pricing\Coupon;
use DevCarl\Extensions\Multiresorts\Pricing\ExtraService;
use DevCarl\Extensions\Multiresorts\Pricing\Tax;

/**
 * Prices of a booking cart, in cents: rooms (VAT included), taxes and fees
 * added, services (VAT included, the mandatory ones always), activities, the
 * promo code taken off the rooms, and their total.
 */
final class CartQuote
{
    /** @var CartLine[] */
    public $lines;
    /** @var int */
    public $roomAmount = 0;
    /** @var int VAT included in the room amount. */
    public $vatAmount = 0;
    /** @var int Taxes and fees added to the room amount. */
    public $feesAmount = 0;
    /** @var int */
    public $total = 0;
    /** @var array<int,array{tax:Tax,amount:int}> Tax id => tax and amount over every line. */
    public $taxes = [];
    /** @var array<int,array{service:ExtraService,quantity:int,amount:int,vat:int}> Service id => line. */
    public $extras;
    /** @var int Services, VAT included. */
    public $extrasAmount = 0;
    /** @var array<int,array{item:array,activity:?\DevCarl\Extensions\Multiresorts\Pricing\Activity,slot:?array,amount:int,vat:int,error:?string}> See ActivitiesCalculator::lines(). */
    public $activities;
    /** @var int Activities, VAT included. */
    public $activitiesAmount = 0;
    /** @var Coupon|null Promo code applied. */
    public $coupon;
    /** @var int Amount taken off the rooms by the promo code. */
    public $discount = 0;
    /** @var string|null Why the promo code of the cart does not apply (front text key). */
    public $couponError;
    /** @var bool Activities booked alone, without rooms. */
    public $activityOnly;

    /**
     * @param CartLine[] $lines
     * @param array<int,array{service:ExtraService,quantity:int,amount:int,vat:int}> $extras See ExtrasCalculator::lines().
     * @param array{coupon:Coupon,amount:int}|null $coupon Promo code and the amount it takes off the rooms.
     * @param array $activities See ActivitiesCalculator::lines().
     * @param bool $activityOnly Activities booked alone, without rooms.
     */
    public function __construct(array $lines, array $extras = [], ?array $coupon = null, array $activities = [], bool $activityOnly = false)
    {
        $this->activityOnly = $activityOnly && $lines === [];
        $this->lines = $lines;
        $this->extras = $extras;
        $this->activities = $activities;
        foreach ($lines as $line) {
            if (!$line->isBookable()) {
                continue;
            }
            $this->roomAmount += $line->offer->roomAmount;
            $this->total += $line->offer->total;
            foreach ($line->offer->taxes as $taxLine) {
                $tax = $taxLine['tax'];
                if (!isset($this->taxes[$tax->id])) {
                    $this->taxes[$tax->id] = ['tax' => $tax, 'amount' => 0];
                }
                $this->taxes[$tax->id]['amount'] += $taxLine['amount'];
                if ($tax->isIncluded()) {
                    $this->vatAmount += $taxLine['amount'];
                } else {
                    $this->feesAmount += $taxLine['amount'];
                }
            }
        }
        foreach ($extras as $extra) {
            $this->extrasAmount += $extra['amount'];
            $this->vatAmount += $extra['vat'];
        }
        $this->total += $this->extrasAmount;
        foreach ($activities as $activity) {
            $this->activitiesAmount += $activity['amount'];
            $this->vatAmount += $activity['vat'];
        }
        $this->total += $this->activitiesAmount;

        if ($coupon !== null && $coupon['amount'] > 0 && $this->roomAmount > 0) {
            $this->coupon = $coupon['coupon'];
            $this->discount = min($coupon['amount'], $this->roomAmount);
            // The VAT included in the rooms goes down with their price.
            $share = $this->discount / $this->roomAmount;
            foreach ($this->taxes as $id => $taxLine) {
                if ($taxLine['tax']->isIncluded()) {
                    $cut = (int) round($taxLine['amount'] * $share);
                    $this->taxes[$id]['amount'] -= $cut;
                    $this->vatAmount -= $cut;
                }
            }
            $this->total -= $this->discount;
        }
    }

    /**
     * Whether every line can be booked.
     */
    public function isBookable(): bool
    {
        if ($this->lines === [] && (!$this->activityOnly || $this->activities === [])) {
            return false;
        }
        foreach ($this->lines as $line) {
            if (!$line->isBookable()) {
                return false;
            }
        }
        foreach ($this->activities as $activity) {
            if ($activity['error'] !== null) {
                return false;
            }
        }

        return true;
    }

    public function adults(): int
    {
        if ($this->activityOnly) {
            return (int) max(array_map(static function (array $line) {
                return (int) $line['item']['adults'];
            }, $this->activities) ?: [0]);
        }

        return array_sum(array_map(static function (CartLine $line) {
            return (int) $line->item['adults'];
        }, $this->lines));
    }

    public function children(): int
    {
        if ($this->activityOnly) {
            return (int) max(array_map(static function (array $line) {
                return (int) $line['item']['children'];
            }, $this->activities) ?: [0]);
        }

        return array_sum(array_map(static function (CartLine $line) {
            return count($line->item['ages']);
        }, $this->lines));
    }

    /**
     * Amount the prepayment "first night" asks: the first night of every
     * room, or the whole activities booked alone.
     */
    public function firstNight(): int
    {
        if ($this->activityOnly) {
            return $this->total;
        }
        $amount = 0;
        foreach ($this->lines as $line) {
            if ($line->offer !== null && $line->offer->nights !== []) {
                $amount += (int) reset($line->offer->nights);
            }
        }

        return $amount;
    }
}
