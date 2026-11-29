<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Quality\Dtos;

use DDD\Domain\AI\Entities\Conversations\Quality\AgentQualityFailureGroups;
use DDD\Infrastructure\Base\DateTime\Date;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The failures of a period, grouped by kind and by the tool or model they happened with. */
class AdminAgentQualityFailuresGetResponseDto extends RestResponseDto
{
    /** @var Date The first day of the period (inclusive) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public Date $rangeFrom;

    /** @var Date The last day of the period (inclusive) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public Date $rangeTo;

    /** @var AgentQualityFailureGroups The groups, the most frequent first; each names its newest conversation */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentQualityFailureGroups $failures;

    /** @var bool True when a read reached its row limit: the counts are a lower bound */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public bool $isTruncated = false;

    /** @var string[] The parts that could not be read (`toolCalls`, `errorRows`, `turnEnds`, `stuckRuns`); empty = everything was read */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public array $unavailableParts = [];
}
