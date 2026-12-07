<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Connections\Dtos;

use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The range listAgenda reads, across the calendars of one connection. */
class AgentConnectionCalendarAgendaRequestDto extends RequestDto
{
    /** @var string|null The connection by its name or id (listConnections); omitted = the only or default one */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $connection = null;

    /** @var DateTime The start, ISO 8601 with offset */
    #[Parameter(in: Parameter::BODY, required: true)]
    public DateTime $fromTime;

    /** @var DateTime The end, ISO 8601 with offset */
    #[Parameter(in: Parameter::BODY, required: true)]
    public DateTime $toTime;

    /** @var string[] Calendar ids (listCalendars); default every calendar released here */
    #[Parameter(in: Parameter::BODY, required: false)]
    public array $calendarIds = [];

    /** @var string|null A short headline in the owner's language and words for what is shown ("This week", "Next Tuesday"); omitted = a plain headline */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $title = null;
}
