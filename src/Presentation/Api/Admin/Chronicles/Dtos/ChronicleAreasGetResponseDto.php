<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Chronicles\Dtos;

use DDD\Domain\AI\Entities\Chronicles\ChronicleAreas;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The chronicle areas the account reads, OVERALL first, then the host's in write order; and the chronicle's zone. */
class ChronicleAreasGetResponseDto extends RestResponseDto
{
    /** @var ChronicleAreas The readable areas */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public ChronicleAreas $chronicleAreas;

    /** @var string The zone of the chronicle's calendar, e.g. `Europe/Berlin` */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public string $timezone = 'UTC';
}
