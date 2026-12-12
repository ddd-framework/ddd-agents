<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Agents\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** Input of `enhanceImage`: one picture improved and enlarged; the original stays unchanged. */
class AgentImageEnhanceRequestDto extends RequestDto
{
    /** @var string The picture (`drive/<id>`, `media/<id>`, a chat attachment's reference or a drive path; required) */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $image = '';

    /** @var string|null What else to improve (e.g. "brighter, warmer light"); the content always stays */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $instructions = null;

    /** @var int|null The longest edge of the result in pixels (default 2048, at most 3840) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?int $longEdgePixels = null;

    /** @var string|null low, medium, high (default for an enhancement) or auto */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $quality = null;

    /** @var string|null A model of listImageModels; leave it out for the default */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $model = null;

    /** @var string|null png (default), jpeg or webp */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $outputFormat = null;

    /** @var string|null A few words for the file name */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $fileName = null;
}
