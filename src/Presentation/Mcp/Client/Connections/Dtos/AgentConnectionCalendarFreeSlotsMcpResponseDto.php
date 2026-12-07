<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Connections\Dtos;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionCalendarFreeSlots;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The answer of findFreeSlots: the connection's answer with the free slots computed from the busy periods. */
class AgentConnectionCalendarFreeSlotsMcpResponseDto extends AgentConnectionResultMcpResponseDto
{
    /** @var string|null The time zone of the slots and the day window */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $timeZone = null;

    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?AgentConnectionCalendarFreeSlots $freeSlots = null;
}
