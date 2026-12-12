<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Agents\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** Input of `removeBackground`: the subject of one picture on a transparent background; the original stays unchanged. */
class AgentImageBackgroundRemovalRequestDto extends RequestDto
{
    /** @var string The picture (`drive/<id>`, `media/<id>`, a chat attachment's reference or a drive path; required) */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $image = '';

    /** @var string|null Which subject to keep when the picture shows several (e.g. "the red bike in front") */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $subject = null;

    /** @var string|null A model of listImageModels; leave it out for the default */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $model = null;

    /** @var string|null low, medium, high (default for a cut-out) or auto */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $quality = null;

    /** @var string|null png (default) or webp */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $outputFormat = null;

    /** @var string|null A few words for the file name */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $fileName = null;
}
