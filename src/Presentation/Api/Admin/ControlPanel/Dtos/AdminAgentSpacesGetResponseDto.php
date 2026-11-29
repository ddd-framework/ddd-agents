<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\ControlPanel\Dtos;

use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentControlPanelSpaces;
use DDD\Infrastructure\Base\DateTime\Date;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The agent spaces conversations were started for in a period, the busiest first. */
class AdminAgentSpacesGetResponseDto extends RestResponseDto
{
    /** @var Date The first day of the period (inclusive) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public Date $rangeFrom;

    /** @var Date The last day of the period (inclusive) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public Date $rangeTo;

    /** @var AgentControlPanelSpaces The spaces; the row without a space id counts the conversations at account level */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentControlPanelSpaces $spaces;
}
