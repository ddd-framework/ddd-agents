<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Connections\Dtos;

use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** What findFreeSlots looks for: free times of a length in a range, inside a day window. */
class AgentConnectionCalendarFreeSlotsRequestDto extends RequestDto
{
    /** @var string|null The connection by its name or id (listConnections); omitted = the only or default one */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $connection = null;

    /** @var string[] Calendar ids whose busy times count (also colleagues' addresses); default the calendars released here, else primary */
    #[Parameter(in: Parameter::BODY, required: false)]
    public array $calendarIds = [];

    /** @var DateTime The start, ISO 8601 with offset */
    #[Parameter(in: Parameter::BODY, required: true)]
    public DateTime $fromTime;

    /** @var DateTime The end, ISO 8601 with offset */
    #[Parameter(in: Parameter::BODY, required: true)]
    public DateTime $toTime;

    /** @var int The length of a slot in minutes (default 60) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public int $durationMinutes = 60;

    /** @var string|null The earliest start on a day, HH:MM in the owner's time zone (default 08:00) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $dayStartTime = null;

    /** @var string|null The latest end on a day, HH:MM in the owner's time zone (default 18:00) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $dayEndTime = null;

    /** @var bool Saturdays and Sundays count (default false) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public bool $includeWeekends = false;
}
