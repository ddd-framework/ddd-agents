<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionApplicationCeiling;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionCeilingsGetResponseDto extends RestResponseDto
{
    /** @var AgentConnectionApplicationCeiling[] */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $ceilings = [];
}
