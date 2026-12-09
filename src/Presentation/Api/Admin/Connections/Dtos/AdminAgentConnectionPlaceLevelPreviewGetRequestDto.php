<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionPlaceLevelPreviewGetRequestDto extends RequestDto
{
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $connectionId;
    /** @var string "owner" or "space-<id>" */
    #[Parameter(in: Parameter::QUERY, required: true)]
    public string $placeKey = '';

    #[Parameter(in: Parameter::QUERY, required: true)]
    public string $capability = '';

    /** @var string A level, OFF, or FOLLOWS_CONNECTION (a space follows the connection) */
    #[Parameter(in: Parameter::QUERY, required: true)]
    public string $level = '';
}
