<?php

namespace DevCarl\Extensions\Multiresorts\Pricing;

/**
 * Service added to a stay (breakfast, cleaning, towels, pet, parking…). Its
 * price, VAT included, is counted per stay or per night, for the booking,
 * each room, each guest, adult or child; the guest may choose a quantity.
 * A mandatory service is always counted, so the prices shown include it.
 */
final class ExtraService
{
    public const PER_STAY = 'stay';
    public const PER_NIGHT = 'night';
    public const BASES = [self::PER_STAY, self::PER_NIGHT];

    public const FOR_BOOKING = 'booking';
    public const FOR_ROOM = 'room';
    public const FOR_PERSON = 'person';
    public const FOR_ADULT = 'adult';
    public const FOR_CHILD = 'child';
    public const TARGETS = [self::FOR_BOOKING, self::FOR_ROOM, self::FOR_PERSON, self::FOR_ADULT, self::FOR_CHILD];

    /** @var int */
    public $id;
    /** @var string */
    public $title;
    /** @var string */
    public $description;
    /** @var int[] Rooms the service applies to; empty for every room of the hotel. */
    public $roomIds;
    /** @var string One of BASES. */
    public $basis;
    /** @var string One of TARGETS. */
    public $target;
    /** @var int Price in cents, VAT included. */
    public $price;
    /** @var float VAT rate included in the price, in percent. */
    public $vatRate;
    /** @var bool */
    public $mandatory;
    /** @var int Largest quantity the guest may choose; 1 for a simple choice. */
    public $maxQuantity;
    /** @var string|null First night (Y-m-d) the service is offered. */
    public $startDate;
    /** @var string|null Last night (Y-m-d) the service is offered. */
    public $endDate;
    /** @var string Icon of the icon catalogue. */
    public $icon;

    /**
     * @param int[] $roomIds
     */
    public function __construct(
        int $id,
        string $title,
        int $price,
        string $basis = self::PER_STAY,
        string $target = self::FOR_BOOKING,
        array $roomIds = [],
        bool $mandatory = false,
        int $maxQuantity = 1,
        float $vatRate = 0.0,
        ?string $startDate = null,
        ?string $endDate = null,
        string $description = '',
        string $icon = ''
    ) {
        $this->id = $id;
        $this->title = $title;
        $this->price = max(0, $price);
        $this->basis = in_array($basis, self::BASES, true) ? $basis : self::PER_STAY;
        $this->target = in_array($target, self::TARGETS, true) ? $target : self::FOR_BOOKING;
        $this->roomIds = array_values(array_unique(array_map('intval', $roomIds)));
        $this->mandatory = $mandatory;
        $this->maxQuantity = $mandatory ? 1 : max(1, $maxQuantity);
        $this->vatRate = max(0.0, $vatRate);
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->description = $description;
        $this->icon = $icon;
    }

    /**
     * Nights of the stay when the service is offered.
     *
     * @param string[] $nights Y-m-d.
     * @return string[]
     */
    public function nightsOffered(array $nights): array
    {
        return array_values(array_filter($nights, function (string $night) {
            return ($this->startDate === null || $night >= $this->startDate) && ($this->endDate === null || $night <= $this->endDate);
        }));
    }

    /**
     * Rooms of the stay the service applies to.
     *
     * @param array<int,array{room:int,adults:int,ages:int[]}> $rooms Rooms booked, with their guests.
     * @return array<int,array{room:int,adults:int,ages:int[]}>
     */
    public function roomsConcerned(array $rooms): array
    {
        return array_values(array_filter($rooms, function (array $room) {
            return $this->roomIds === [] || in_array((int) $room['room'], $this->roomIds, true);
        }));
    }

    /**
     * Whether the service can be added to this stay.
     *
     * @param string[] $nights
     * @param array<int,array{room:int,adults:int,ages:int[]}> $rooms
     */
    public function isOffered(array $nights, array $rooms): bool
    {
        return $this->nightsOffered($nights) !== [] && $this->units($rooms) > 0;
    }

    /**
     * Price for the stay, in cents: price × units × nights × quantity.
     *
     * @param string[] $nights
     * @param array<int,array{room:int,adults:int,ages:int[]}> $rooms
     */
    public function amount(array $nights, array $rooms, int $quantity = 1): int
    {
        $quantity = max(0, min($this->maxQuantity, $quantity));
        $nightCount = count($this->nightsOffered($nights));
        if ($quantity === 0 || $nightCount === 0) {
            return 0;
        }

        return $this->price * $this->units($rooms) * ($this->basis === self::PER_NIGHT ? $nightCount : 1) * $quantity;
    }

    /**
     * VAT included in an amount, in cents.
     */
    public function vatOf(int $amount): int
    {
        return $this->vatRate > 0 ? (int) round($amount - $amount / (1 + $this->vatRate / 100)) : 0;
    }

    /**
     * Rooms, guests, adults or children the price applies to.
     *
     * @param array<int,array{room:int,adults:int,ages:int[]}> $rooms
     */
    private function units(array $rooms): int
    {
        $rooms = $this->roomsConcerned($rooms);
        if ($rooms === []) {
            return 0;
        }
        switch ($this->target) {
            case self::FOR_ROOM:
                return count($rooms);
            case self::FOR_PERSON:
                return array_sum(array_map(static function (array $room) {
                    return (int) $room['adults'] + count($room['ages']);
                }, $rooms));
            case self::FOR_ADULT:
                return array_sum(array_column($rooms, 'adults'));
            case self::FOR_CHILD:
                return array_sum(array_map(static function (array $room) {
                    return count($room['ages']);
                }, $rooms));
            default:
                return 1;
        }
    }
}
