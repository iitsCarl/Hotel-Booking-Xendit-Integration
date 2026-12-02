<?php

namespace DevCarl\Extensions\Multiresorts\Calendars;

/**
 * What a sync does to the events of a calendar and to their bookings.
 */
final class SyncPlan
{
    /**
     * Events read, then the known ones no longer in the feed (seen false).
     *
     * @var array<int,array{id:?int,uid:string,start:string,end:string,summary:string,description:string,link:string,kind:string,state:string,booking:?int,action:string,seen:bool}>
     */
    public $events = [];

    /** @var bool Removals held back: the feed is empty while stays are to come. */
    public $held = false;

    /** @var int Empty feeds read in a row, removals held back. */
    public $emptyCount = 0;

    public function count(string $action): int
    {
        return count(array_filter($this->events, static function (array $event) use ($action) {
            return $event['action'] === $action;
        }));
    }

    public function changes(): bool
    {
        return $this->held || $this->count(CalendarSync::CREATE) + $this->count(CalendarSync::MOVE) + $this->count(CalendarSync::CANCEL) > 0;
    }
}
