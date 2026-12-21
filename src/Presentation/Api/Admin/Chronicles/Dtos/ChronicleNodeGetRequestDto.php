<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Chronicles\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** One chronicle entry by id. */
class ChronicleNodeGetRequestDto extends RequestDto
{
    /** @var int The id of the entry */
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $chronicleNodeId;
}
