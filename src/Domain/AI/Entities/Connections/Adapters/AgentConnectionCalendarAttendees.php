<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The attendees of a calendar event, one per address ({@see AgentConnectionCalendarAttendee::uniqueKey()}).
 *
 * @property AgentConnectionCalendarAttendee[] $elements
 * @method AgentConnectionCalendarAttendee[] getElements()
 * @method AgentConnectionCalendarAttendee|null first()
 */
class AgentConnectionCalendarAttendees extends ObjectSet
{
    /** The attendee of an address (any case), or null */
    public function findByAddress(string $address): ?AgentConnectionCalendarAttendee
    {
        $normalizedAddress = mb_strtolower(trim($address));
        foreach ($this->getElements() as $calendarAttendee) {
            if ($calendarAttendee->address === $normalizedAddress) {
                return $calendarAttendee;
            }
        }
        return null;
    }

    /** The attendee that is the connected account itself, or null */
    public function findSelf(): ?AgentConnectionCalendarAttendee
    {
        foreach ($this->getElements() as $calendarAttendee) {
            if ($calendarAttendee->isSelf) {
                return $calendarAttendee;
            }
        }
        return null;
    }
}
