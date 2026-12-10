<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Services\Probes;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * Input of the probe shell tool: the shape of the sandbox's `shell` (a command line), plus a required working folder
 * read from the query and a label read from a header, so every place an argument is mirrored to is covered.
 */
class ProbeShellCommandRequestDto extends RequestDto
{
    /** @var string|null The command line */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $command = null;

    /** @var string|null The folder the command runs in (required) */
    #[Parameter(in: Parameter::QUERY, required: true)]
    public ?string $workingFolder = null;

    /** @var string|null A label of the run */
    #[Parameter(in: Parameter::HEADER, required: false)]
    public ?string $runLabel = null;
}
