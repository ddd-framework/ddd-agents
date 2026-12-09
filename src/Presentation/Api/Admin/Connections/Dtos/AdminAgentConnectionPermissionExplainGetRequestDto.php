<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionPermissionExplainGetRequestDto extends RequestDto
{
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $connectionId;
    #[Parameter(in: Parameter::QUERY, required: true)]
    public string $capability = '';

    /** @var string "owner" or "space-<id>" */
    #[Parameter(in: Parameter::QUERY, required: true)]
    public string $placeKey = '';

    /** @var string|null The level a step needed (a refusal); empty = explain the cell */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $neededLevel = null;
}
