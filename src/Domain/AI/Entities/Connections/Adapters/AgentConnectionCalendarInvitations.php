<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The open invitations of a range, one per event or series ({@see AgentConnectionCalendarInvitation::uniqueKey()}),
 * earliest first.
 *
 * @property AgentConnectionCalendarInvitation[] $elements
 * @method AgentConnectionCalendarInvitation[] getElements()
 * @method AgentConnectionCalendarInvitation|null first()
 * @method AgentConnectionCalendarInvitation|null getByUniqueKey(string $uniqueKey)
 */
class AgentConnectionCalendarInvitations extends ObjectSet
{
    /**
     * Adds the open invitation an event is; an occurrence of a series already listed counts as one more occurrence of
     * it. False when the event is no open invitation.
     */
    public function addOpenInvitationOfEvent(AgentConnectionCalendarEvent $calendarEvent, ?string $connectionAddress = null): bool
    {
        $calendarInvitation = AgentConnectionCalendarInvitation::fromCalendarEvent($calendarEvent, $connectionAddress);
        if ($calendarInvitation === null) {
            return false;
        }
        $listedInvitation = $this->getByUniqueKey($calendarInvitation->uniqueKey());
        if ($listedInvitation instanceof AgentConnectionCalendarInvitation) {
            $listedInvitation->occurrenceCount++;
            return true;
        }
        $this->add($calendarInvitation);
        return true;
    }

    /** The invitation of an event id (an occurrence listed or the event itself), or null */
    public function findByEventId(string $eventId): ?AgentConnectionCalendarInvitation
    {
        foreach ($this->getElements() as $calendarInvitation) {
            if ($calendarInvitation->eventId === $eventId) {
                return $calendarInvitation;
            }
        }
        return null;
    }
}
