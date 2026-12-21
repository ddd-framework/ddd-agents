<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Chronicles\Dtos;

use DDD\Domain\AI\Entities\Chronicles\ChronicleNodes;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** A page of chronicle entries. */
class ChronicleNodesGetResponseDto extends RestResponseDto
{
    /** @var ChronicleNodes The entries */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public ChronicleNodes $chronicleNodes;
}
