<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Services\Probes;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** Input of the probe file write: the shape of the sandbox's `writeWorkspaceFile` (a path and the whole content). */
class ProbeWorkspaceFileWriteRequestDto extends RequestDto
{
    /** @var string|null Path relative to the workspace */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $path = null;

    /** @var string|null The whole content */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $content = null;
}
