<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** Which invitation answerCalendarInvitation answers, and how. */
class AgentConnectionCalendarInvitationAnswerRequestDto extends RequestDto
{
    /** @var string|null The connection by its name or id (listConnections); omitted = the only or default one */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $connection = null;

    /** @var string The calendar of the event (listCalendarInvitations, listCalendarEvents); default primary */
    #[Parameter(in: Parameter::BODY, required: false)]
    public string $calendarId = 'primary';

    /** @var string (required) The event's id (listCalendarInvitations, listCalendarEvents, listAgenda) */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $eventId = '';

    /** @var string (required) accepted, tentative or declined */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $response = '';

    /** @var string|null A short comment for the organizer, in the owner's words; omitted = none */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $comment = null;

    /** @var string THIS_EVENT (default: this one event, one occurrence of a series) or SERIES (every occurrence of the series) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public string $scope = 'THIS_EVENT';

    /** @var bool Tell the organizer of the answer (default true); false answers silently */
    #[Parameter(in: Parameter::BODY, required: false)]
    public bool $notifyOrganizer = true;
}
