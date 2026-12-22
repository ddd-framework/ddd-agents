<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections\Adapters;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarInvitationAnswer;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;

/**
 * A calendar whose invitations the connected account can answer (accept, tentative, decline). Optional beside
 * {@see CalendarAgentConnectionAdapter}: a calendar adapter without it answers no invitation, the tool
 * `answerCalendarInvitation` refuses ("cannot do this"). The open invitations themselves are read through
 * {@see CalendarAgentConnectionAdapter::listCalendarEvents()} (the account's own attendee entry, `isSelf`, answering
 * `needsAction`).
 */
interface CalendarInvitationsAgentConnectionAdapter
{
    /**
     * Writes the answer into the connected account's OWN attendee entry of the event `$invitationAnswer` names (the
     * occurrence, or the series' event for the whole series): its response status and, when given, its comment. Never
     * another attendee and never the event itself. Refused when the event is gone, when it changed since it was read
     * (its `etag` differs, {@see CalendarAgentConnectionAdapter::EVENT_CHANGED_SINCE_READ}), when the account is no
     * attendee ({@see AgentConnectionCalendarInvitationAnswer::NOT_AN_ATTENDEE}) or organizes it
     * ({@see AgentConnectionCalendarInvitationAnswer::ORGANIZER_OF_EVENT}).
     *
     * @throws AgentConnectionRefusedException
     */
    public function answerCalendarInvitation(AgentConnectionCalendarInvitationAnswer $invitationAnswer): AgentConnectionSendResult;
}
