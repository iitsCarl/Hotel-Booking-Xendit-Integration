<?php

namespace DevCarl\Extensions\Multiresorts\Calendars;

use DevCarl\Extensions\Multiresorts\Pricing\Stay;

/**
 * An event of a calendar feed: the nights it takes, from its first night
 * (start) to the day it ends (end, like the departure of a stay), as Y-m-d
 * dates.
 */
final class IcalEvent
{
    /** @var string */
    public $uid;
    /** @var string */
    public $start;
    /** @var string */
    public $end;
    /** @var string */
    public $summary;
    /** @var string */
    public $description;
    /** @var string Link given by the platform (the reservation on Airbnb), or ''. */
    public $link;

    public function __construct(string $uid, string $start, string $end, string $summary = '', string $description = '', string $link = '')
    {
        $this->uid = $uid;
        $this->start = $start;
        $this->end = $end;
        $this->summary = $summary;
        $this->description = $description;
        $this->link = $link;
    }

    public function nights(): int
    {
        return Stay::daysBetween($this->start, $this->end);
    }
}
