<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** Since 0.41.0 */
class AdminAgentConnectionMailSignaturesGetRequestDto extends RequestDto
{
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $connectionId;

    /** @var bool Compare with the provider's signatures first (a change there becomes a version); false = stored state only */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public bool $syncWithProvider = true;
}
