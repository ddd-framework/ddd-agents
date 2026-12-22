<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Domain\AI\Entities\Connections\AgentConnectionCapabilityCeilings;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundaries;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * A release of a connection to every space the signed-in account may share it with, those created later included
 * (`AgentConnectionRelease::TARGET_ACCOUNT_SPACES`): the same ceilings and boundaries as a release to one space
 */
class AdminAgentConnectionAccountSpacesReleasePostRequestDto extends RequestDto
{
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $connectionId;

    /** @var AgentConnectionCapabilityCeilings|null the ceiling per capability, each lowered to what the application allows; a capability not named stays OFF, and null or no level above OFF is refused (400) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?AgentConnectionCapabilityCeilings $capabilityCeilings = null;

    /** @var AgentConnectionScopeBoundaries|null boundaries for every covered space; null = none beyond the connection's own */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?AgentConnectionScopeBoundaries $scopeBoundaries = null;
}
