<?php

namespace DevCarl\Extensions\Multiresorts\Booking;

/**
 * Outcome of a booking attempt: the booking created, or a front text key and
 * the current prices of the cart.
 */
final class BookingResult
{
    /** @var int */
    public $id = 0;
    /** @var string */
    public $reference = '';
    /** @var string Private key of the guest link. */
    public $key = '';
    /** @var string */
    public $status = '';
    /** @var string|null */
    public $error;
    /** @var CartQuote|null */
    public $quote;

    public static function placed(int $id, string $reference, string $key, string $status): self
    {
        $result = new self();
        $result->id = $id;
        $result->reference = $reference;
        $result->key = $key;
        $result->status = $status;

        return $result;
    }

    public static function failed(string $error, ?CartQuote $quote = null): self
    {
        $result = new self();
        $result->error = $error;
        $result->quote = $quote;

        return $result;
    }

    public function isPlaced(): bool
    {
        return $this->error === null && $this->id > 0;
    }
}
