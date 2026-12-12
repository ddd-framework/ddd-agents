<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceChoices;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The spaces the caller may choose, grouped in the order Shared, Personal (then, in a later release, the record kinds).
 */
class AgentSpacesGetResponseDto extends RestResponseDto
{
    /** @var AgentSpaceChoices The choices of this page */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentSpaceChoices $agentSpaceChoices;

    /** @var int How many choices matched the search before skip and top */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public int $totalCount = 0;

    /** @var string|null The key of the caller's default space; null = a start without a key runs at account level */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $defaultAgentSpaceKey = null;

    /** @var bool Whether the anchored spaces can be used here; false = no chip */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public bool $isAvailable = false;
}
