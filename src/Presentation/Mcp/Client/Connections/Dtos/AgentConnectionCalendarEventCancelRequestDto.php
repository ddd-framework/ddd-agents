<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** Which event cancelCalendarEvent cancels. */
class AgentConnectionCalendarEventCancelRequestDto extends RequestDto
{
    /** @var string|null The connection by its name or id (listConnections); omitted = the only or default one */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $connection = null;

    /** @var string The calendar of the event (listCalendarEvents, listAgenda); default primary */
    #[Parameter(in: Parameter::BODY, required: false)]
    public string $calendarId = 'primary';

    /** @var string (required) The event's id (listCalendarEvents, listAgenda) */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $eventId = '';

    /** @var bool Send the attendees the cancellation (default true) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public bool $notifyAttendees = true;
}
