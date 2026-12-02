<?php

namespace DevCarl\Extensions\Multiresorts\Calendars;

/**
 * Events read from a calendar feed, and those left out by reason.
 */
final class IcalFeed
{
    /** @var IcalEvent[] */
    public $events = [];

    /** @var array<string,int> IcalReader::SKIP_* => number of events. */
    public $skipped = [];

    public function skip(string $reason): void
    {
        $this->skipped[$reason] = ($this->skipped[$reason] ?? 0) + 1;
    }
}
