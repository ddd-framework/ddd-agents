<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Mandates\Dtos;

use DDD\Domain\AI\Entities\Mandates\AgentMandateListItem;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The answer of an action on a mandate: the mandate as it is now. */
class AdminAgentMandateActionPostResponseDto extends RestResponseDto
{
    /** @var AgentMandateListItem The mandate after the action */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentMandateListItem $item;
}
