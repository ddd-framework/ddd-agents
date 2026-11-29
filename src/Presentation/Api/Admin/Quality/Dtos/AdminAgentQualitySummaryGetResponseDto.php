<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Quality\Dtos;

use DDD\Domain\AI\Entities\Conversations\Quality\AgentQualitySummary;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The quality figures of a period at a glance. */
class AdminAgentQualitySummaryGetResponseDto extends RestResponseDto
{
    /** @var AgentQualitySummary The figures of the period, of the period before it, and the newest evaluation run */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentQualitySummary $summary;
}
