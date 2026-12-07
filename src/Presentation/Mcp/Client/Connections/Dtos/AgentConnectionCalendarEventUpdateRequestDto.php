<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Connections\Dtos;

use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** What updateCalendarEvent changes: only the fields given; an omitted field stays as it is. */
class AgentConnectionCalendarEventUpdateRequestDto extends RequestDto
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

    /** @var string|null A new title */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $title = null;

    /** @var DateTime|null A new start, ISO 8601 with offset; give the end too when the length changes */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?DateTime $startsAt = null;

    /** @var DateTime|null A new end, ISO 8601 with offset; for all day the day after the last day */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?DateTime $endsAt = null;

    /** @var bool|null Make the event all day (true) or timed (false) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?bool $isAllDay = null;

    /** @var string|null A new place; empty text removes it */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $location = null;

    /** @var string|null A new description; empty text removes it */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $description = null;

    /** @var string[]|null The complete new list of attendee addresses (new ones are invited, missing ones removed); omitted = unchanged */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?array $attendees = null;

    /** @var bool Tell the attendees about the change (default true) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public bool $notifyAttendees = true;
}
