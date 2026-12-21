<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Chronicles\Dtos;

use DDD\Domain\AI\Entities\Chronicles\ChronicleNode;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** One chronicle entry with its text, attention items, numbers and records. */
class ChronicleNodeGetResponseDto extends RestResponseDto
{
    /** @var ChronicleNode The entry */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public ChronicleNode $chronicleNode;
}
