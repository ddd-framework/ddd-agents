<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** Name and pause state of a connection (sharing: `release` / `placeLevel`; reading limits: `readBoundary`; standard: `main`) */
class AdminAgentConnectionSettingsPostRequestDto extends RequestDto
{
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $connectionId;

    /** @var string|null The name of the connection; empty = the provider's name again; null = unchanged */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $displayName = null;

    /** @var bool|null true pauses a connected connection, false resumes a paused one; null = unchanged */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?bool $paused = null;
}
