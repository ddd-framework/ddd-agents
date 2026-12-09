<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionPurposePostRequestDto extends RequestDto
{
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $connectionId;
    /** @var string PERSONAL, AGENT or TEAM (the current one: the reset to its preset) */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $purpose = '';

    /** @var string[] The keys of the preview's raising lines the person ticked (a lowering always applies) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public array $acceptedLineKeys = [];

    /** @var bool A narrower purpose keeps its releases (every step there then needs the owner's yes) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public bool $keepReleases = false;
}
