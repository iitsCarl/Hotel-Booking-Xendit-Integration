<?php

namespace DevCarl\Extensions\Multiresorts\Calendars;

/**
 * Decides what the events read from a platform feed do: the stays create,
 * move or cancel their booking, the other events hold no nights.
 *
 * - An event is found again by its UID, else by its dates among the known
 *   events not found (a platform changing its UIDs must not cancel and
 *   create every stay at each sync).
 * - An event the hotel chose not to block, or whose booking it cancelled,
 *   stays ignored.
 * - A night blocked by the platform without a reservation (Airbnb "Not
 *   available") is imported only when the calendar asks for it.
 * - Our own events sent back (UID signed by the site) are echoes. Events
 *   that only share the dates of one of our bookings are not: a weekend
 *   booked on both sides is a real double booking, shown as a conflict.
 * - A known event gone from a whole feed cancels its booking when the
 *   arrival is still to come; a stay begun or over is left as it is.
 * - A feed suddenly empty while stays are to come is applied only when read
 *   empty twice in a row: a platform failing is not a wave of cancellations.
 */
final class CalendarSync
{
    public const ACTIVE = 'active';
    public const IGNORED = 'ignored';
    public const ECHO = 'echo';
    public const EXCLUDED = 'excluded';
    public const GONE = 'gone';

    public const STAY = 'stay';
    public const BLOCK = 'block';

    public const CREATE = 'create';
    public const MOVE = 'move';
    public const CANCEL = 'cancel';
    public const KEEP = 'keep';

    private const CANCELLED = 'cancelled';

    /**
     * @param IcalEvent[] $feed Events read from the feed.
     * @param array<int,array{id:int,uid:string,start:string,end:string,kind:string,state:string,booking:?int,booking_status:?string,arrival:?string,departure:?string}> $known
     *        Events kept for the calendar, with the status and dates of their booking.
     * @param string $today Date of the site: stays arriving later are still to come.
     */
    public static function plan(array $feed, array $known, string $platform, bool $importBlocks, string $domain, string $today, int $emptyCount): SyncPlan
    {
        $plan = new SyncPlan();
        $byUid = [];
        foreach ($known as $event) {
            $byUid[$event['uid']] = $event;
        }

        $matched = [];
        $pending = [];
        $seen = [];
        $uids = [];
        foreach ($feed as $event) {
            if (isset($uids[$event->uid])) {
                continue;
            }
            $uids[$event->uid] = true;
            if (isset($byUid[$event->uid])) {
                $seen[$byUid[$event->uid]['id']] = true;
                $matched[] = [$event, $byUid[$event->uid]];
            } else {
                $pending[] = $event;
            }
        }
        foreach ($pending as $event) {
            $found = null;
            foreach ($known as $candidate) {
                if (!isset($seen[$candidate['id']]) && !isset($uids[$candidate['uid']]) && $candidate['state'] !== self::GONE
                    && $candidate['start'] === $event->start && $candidate['end'] === $event->end) {
                    $found = $candidate;
                    $seen[$candidate['id']] = true;
                    break;
                }
            }
            $matched[] = [$event, $found];
        }

        foreach ($matched as [$event, $previous]) {
            $booking = $previous['booking'] ?? null;
            $holding = $booking !== null && ($previous['booking_status'] ?? self::CANCELLED) !== self::CANCELLED;
            $kind = CalendarPlatform::isBlock($platform, $event->summary) ? self::BLOCK : self::STAY;
            // The hotel ignored the event, or cancelled the booking of an active one.
            $ignored = $previous !== null
                && ($previous['state'] === self::IGNORED || ($previous['state'] === self::ACTIVE && $booking !== null && !$holding));

            if (IcalWriter::isOwnUid($event->uid, $domain)) {
                [$state, $action] = [self::ECHO, $holding ? self::CANCEL : self::KEEP];
            } elseif ($ignored) {
                [$state, $action] = [self::IGNORED, self::KEEP];
            } elseif ($kind === self::BLOCK && !$importBlocks) {
                [$state, $action] = [self::EXCLUDED, $holding ? self::CANCEL : self::KEEP];
            } elseif (!$holding) {
                [$state, $action] = [self::ACTIVE, self::CREATE];
            } else {
                $moved = $previous['arrival'] !== $event->start || $previous['departure'] !== $event->end;
                [$state, $action] = [self::ACTIVE, $moved ? self::MOVE : self::KEEP];
            }

            $plan->events[] = [
                'id' => $previous['id'] ?? null,
                'uid' => $event->uid,
                'start' => $event->start,
                'end' => $event->end,
                'summary' => $event->summary,
                'description' => $event->description,
                'link' => $event->link,
                'kind' => $kind,
                'state' => $state,
                'booking' => $action === self::CREATE ? null : $booking,
                'action' => $action,
                'seen' => true
            ];
        }

        $missing = array_values(array_filter($known, static function (array $event) use ($seen) {
            return !isset($seen[$event['id']]) && $event['state'] !== self::GONE;
        }));
        $toCome = array_filter($missing, static function (array $event) use ($today) {
            return $event['state'] === self::ACTIVE && $event['booking'] !== null
                && ($event['booking_status'] ?? self::CANCELLED) !== self::CANCELLED && (string) $event['arrival'] > $today;
        });
        if ($feed === [] && $toCome !== [] && $emptyCount < 1) {
            $plan->held = true;
            $plan->emptyCount = $emptyCount + 1;

            return $plan;
        }

        foreach ($missing as $event) {
            $holding = $event['booking'] !== null && ($event['booking_status'] ?? self::CANCELLED) !== self::CANCELLED;
            $plan->events[] = [
                'id' => $event['id'],
                'uid' => $event['uid'],
                'start' => $event['start'],
                'end' => $event['end'],
                'summary' => '',
                'description' => '',
                'link' => '',
                'kind' => $event['kind'],
                'state' => self::GONE,
                'booking' => $event['booking'],
                'action' => $holding && (string) $event['arrival'] > $today ? self::CANCEL : self::KEEP,
                'seen' => false
            ];
        }

        return $plan;
    }
}
