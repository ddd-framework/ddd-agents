<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Connections\Dtos;

use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** Which open invitations listCalendarInvitations reads. */
class AgentConnectionCalendarInvitationsRequestDto extends RequestDto
{
    /** @var string|null The connection by its name or id (listConnections); omitted = the only or default one */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $connection = null;

    /** @var string The calendar the invitations are in; default primary */
    #[Parameter(in: Parameter::BODY, required: false)]
    public string $calendarId = 'primary';

    /** @var DateTime|null The start, ISO 8601 with offset; default now */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?DateTime $fromTime = null;

    /** @var DateTime|null The end, ISO 8601 with offset; default four weeks after the start */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?DateTime $toTime = null;

    /** @var string|null A short headline in the owner's language and words for what is shown ("Open invitations this week"); omitted = a plain headline */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $title = null;
}
