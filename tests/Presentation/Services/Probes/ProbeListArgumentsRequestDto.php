<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Services\Probes;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** Input of the probe picture view: a list of files, an object of options and a plain text. */
class ProbeListArgumentsRequestDto extends RequestDto
{
    /** @var string[] The files to look at */
    #[Parameter(in: Parameter::BODY, required: true)]
    public array $files = [];

    /** @var ProbeNoteValueObject|null Options as an object */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?ProbeNoteValueObject $options = null;

    /** @var string|null A text that may look like JSON */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $caption = null;
}
