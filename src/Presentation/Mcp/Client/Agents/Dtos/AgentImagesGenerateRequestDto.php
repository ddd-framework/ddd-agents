<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Agents\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** Input of `generateImages`: new images from a prompt, optionally guided by reference pictures. */
class AgentImagesGenerateRequestDto extends RequestDto
{
    /** @var string The full description of the image: subject, setting, style, light, composition, any text to show in quotes (required) */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $prompt = '';

    /** @var int|null How many variants (1–4; default 1); each costs one image */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?int $count = null;

    /** @var string|null square (default), landscape, portrait, wide (16:9), tall (9:16), squareLarge, wideLarge, tallLarge, auto, or WIDTHxHEIGHT */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $size = null;

    /** @var string|null low, medium (default), high or auto */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $quality = null;

    /** @var bool|null A transparent background (PNG), e.g. for a logo, an icon or a sticker */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?bool $transparentBackground = null;

    /** @var string[] Reference pictures that guide the image (a look, a product, a person, a logo): `drive/<id>`, `media/<id>`, a chat attachment's reference or a drive path; at most 10 */
    #[Parameter(in: Parameter::BODY, required: false)]
    public array $references = [];

    /** @var string|null A model of listImageModels; leave it out for the default */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $model = null;

    /** @var string|null png (default), jpeg or webp */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $outputFormat = null;

    /**
     * @var string|null What the picture shows, in a few plain words without style or technique ("a lion cub sleeping
     *     on a rock"): kept as the file's description, which the drive's search reads. Default: the fileName
     */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $subject = null;

    /** @var string|null A few words for the file name (default: the start of the prompt) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $fileName = null;

    /**
     * @var string|null A folder of your own drive (`work/report/img`): the pictures land there named exactly
     *     `<fileName>.<ext>` (no date). Default: the images folder, `<date> <words>.<ext>`
     */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $folder = null;
}
