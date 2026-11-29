<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\ControlPanel\Dtos;

use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentToolResponseSamples;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The largest responses of one tool in a range. */
class AdminAgentToolResponseSamplesGetResponseDto extends RestResponseDto
{
    /** @var string The tool */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public string $toolName = '';

    /** @var AgentToolResponseSamples The responses, the largest first */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentToolResponseSamples $samples;
}
