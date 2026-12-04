<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * Whether the owner's stop ended the background job, and the state the job holds after the call.
 */
class AIConversationBackgroundJobStopPostResponseDto extends RestResponseDto
{
    /** @var bool Whether this call stopped the job (false: it had ended or was reported before the call) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public bool $isStopped = false;

    /** @var string|null The state of the job after the call ({@see AgentBackgroundJob::STATES}) */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $state = null;
}
