<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Agents\Dtos;

use DDD\Infrastructure\Base\DateTime\Date;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** One chronicle entry: by its id, or by area, interval and a day inside its period. */
class ChronicleNodeGetRequestDto extends RequestDto
{
    /** @var int|null The entry's id (from listChronicleNodes) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?int $chronicleNodeId = null;

    /** @var string|null With interval and date instead of the id: OVERALL or an area */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $area = null;

    /** @var string|null With area and date: DAY, WEEK, MONTH or YEAR */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $interval = null;

    /** @var Date|null With area and interval: a day inside the period */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?Date $date = null;
}
