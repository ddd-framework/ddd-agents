<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Mandates\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The request of an action on one mandate. */
class AdminAgentMandateIdRequestDto extends RequestDto
{
    /** @var int The id of the mandate */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $mandateId;
}
