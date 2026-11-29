<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\ControlPanel\Dtos;

use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentControlPanelStatistics;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The statistics of the control panel for one range. */
class AdminAgentControlPanelStatisticsGetResponseDto extends RestResponseDto
{
    /** @var AgentControlPanelStatistics The statistics */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentControlPanelStatistics $statistics;
}
