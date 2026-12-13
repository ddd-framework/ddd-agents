<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Agents\Dtos;

use DDD\Domain\AI\Entities\Files\Images\AgentImageSetItem;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** Input of `generateImageSet`: several different pictures with one shared description, one short text per picture. */
class AgentImageSetGenerateRequestDto extends RequestDto
{
    /** @var string What every picture shares, written ONCE: style, colours, light, composition, background (required) */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $sharedDescription = '';

    /** @var AgentImageSetItem[] One item per picture: `label` (a few words) and `prompt` (only what THIS picture shows); 2 to 36 items */
    #[Parameter(in: Parameter::BODY, required: true)]
    public array $items = [];

    /** @var string|null The size of every picture: square (default), landscape, portrait, wide, tall, … as in generateImages */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $size = null;

    /** @var string|null low, medium (default), high or auto */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $quality = null;

    /** @var bool|null A transparent background (PNG) for every picture */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?bool $transparentBackground = null;

    /** @var string|null A model of listImageModels; leave it out for the default */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $model = null;

    /**
     * @var string|null A folder of your own drive for the set (`work/report/img`): every picture lands there named exactly
     *     `<label>.png` (a label used twice gets ` (2)`); the result names every path at once. Use a new folder: a name
     *     already taken there gets ` (2)`. Default: the images folder, `<date> <label>.png`
     */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $folder = null;
}
