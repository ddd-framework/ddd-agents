<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;

use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The background jobs of one inspected agent conversation (of the root of its tree), newest first, every field of
 * each job: kind, reference, label, state, who started it, deadline, checks, end, report and outcome.
 */
class AdminAgentConversationBackgroundJobsGetResponseDto extends RestResponseDto
{
    /** @var AgentBackgroundJobs The jobs, newest first, at most 200 */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentBackgroundJobs $elements;
}
