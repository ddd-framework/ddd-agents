<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;

use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectMetrics;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectSegmentCounts;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The metrics of a period of agent conversations, each with the figure of the period of equal length right before, and
 * how many conversations each segment of the list holds.
 */
class AdminAgentConversationMetricsGetResponseDto extends RestResponseDto
{
    /** @var AgentInspectMetrics The metrics */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentInspectMetrics $metrics;

    /**
     * @var AgentInspectSegmentCounts The conversations of each segment under the list's filters: the period of the
     *     request as the list reads it (no period without `from` and `to`), the segment of the request ignored
     */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentInspectSegmentCounts $segmentCounts;
}
