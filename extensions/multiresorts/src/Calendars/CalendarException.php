<?php

namespace DevCarl\Extensions\Multiresorts\Calendars;

/**
 * A calendar feed that cannot be used: unreachable, refused, truncated or not
 * a calendar. Nothing read from it is applied. The reason tells the hotel
 * what to check; the message gives the details for the logs.
 */
final class CalendarException extends \RuntimeException
{
    public const ADDRESS = 'address';
    public const PRIVATE_ADDRESS = 'private';
    public const OWN_FEED = 'own';
    public const DNS = 'dns';
    public const NETWORK = 'network';
    public const NOT_FOUND = 'not_found';
    public const DENIED = 'denied';
    public const HTTP = 'http';
    public const TOO_LARGE = 'too_large';
    public const NOT_CALENDAR = 'not_calendar';
    public const TRUNCATED = 'truncated';
    public const TOO_MANY = 'too_many';
    public const ROOM = 'room';
    public const BUSY = 'busy';

    /** @var string One of the constants. */
    public $reason;

    public function __construct(string $reason, string $message = '')
    {
        parent::__construct($message !== '' ? $message : $reason);
        $this->reason = $reason;
    }
}
