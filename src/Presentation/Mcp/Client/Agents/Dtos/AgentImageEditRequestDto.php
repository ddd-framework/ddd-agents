<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Agents\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** Input of `editImage`: existing pictures changed by instructions; the originals stay unchanged. */
class AgentImageEditRequestDto extends RequestDto
{
    /** @var string[] The pictures: the FIRST is the one changed, further ones are combined into it or guide it (`drive/<id>`, `media/<id>`, a chat attachment's reference or a drive path; required, at most 10) */
    #[Parameter(in: Parameter::BODY, required: true)]
    public array $images = [];

    /** @var string What to change, in full: what stays, what changes and how (required) */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $instructions = '';

    /** @var string|null A mask: a PNG of the same size as the first picture, transparent where it may change */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $mask = null;

    /** @var int|null How many variants (1–4; default 1) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?int $count = null;

    /** @var string|null A size word or WIDTHxHEIGHT (default: the first picture's aspect ratio) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $size = null;

    /** @var string|null low, medium (default), high or auto */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $quality = null;

    /** @var bool|null A transparent background in the result (PNG) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?bool $transparentBackground = null;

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
