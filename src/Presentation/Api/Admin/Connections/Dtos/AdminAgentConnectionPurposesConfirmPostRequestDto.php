<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPurposeConfirmations;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionPurposesConfirmPostRequestDto extends RequestDto
{
    /** @var AgentConnectionPurposeConfirmations What each account is for: one line per account */
    #[Parameter(in: Parameter::BODY, required: true)]
    public AgentConnectionPurposeConfirmations $confirmations;
}
