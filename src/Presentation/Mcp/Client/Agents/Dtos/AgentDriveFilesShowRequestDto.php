<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Agents\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** Input of `showFiles`: files shown to the owner in a file widget in the chat. */
class AgentDriveFilesShowRequestDto extends RequestDto
{
    /** @var string[] The files: workspace paths or references (`drive/<id>`, or `<source>/<id>` of another file source); at most 50 (the server's setting may differ; a refusal names it), committed files only */
    #[Parameter(in: Parameter::BODY, required: true)]
    public array $paths = [];

    /** @var string|null A headline above the files */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $title = null;
}
