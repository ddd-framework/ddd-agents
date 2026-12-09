<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Agents\Dtos;

use DDD\Infrastructure\Validation\Constraints\Choice;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** Input of `showImages`: pictures shown to the owner in the chat as a gallery, optionally to pick from. */
class AgentDriveImagesShowRequestDto extends RequestDto
{
    /** @var string No pick: pictures to look at (default) */
    public const string SELECTION_NONE = 'none';

    /** @var string The owner picks one picture */
    public const string SELECTION_ONE = 'one';

    /** @var string The owner picks one or several pictures */
    public const string SELECTION_MANY = 'many';

    /** @var string[] The pictures, in the order shown: file references (`drive/812`, `images/901`) or drive paths (required, at most 12) */
    #[Parameter(in: Parameter::BODY, required: true)]
    public array $files = [];

    /** @var string[] A short caption per picture, in the order of `files` (optional; an empty string leaves one out) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public array $captions = [];

    /** @var string|null A headline above the pictures, in the owner's language */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $title = null;

    /** @var string|null none (default: to look at), one or many: the owner picks one or several pictures */
    #[Parameter(in: Parameter::BODY, required: false)]
    #[Choice(choices: [self::SELECTION_NONE, self::SELECTION_ONE, self::SELECTION_MANY])]
    public ?string $selection = null;

    /** @var string|null With a pick: what it is for (`logo-candidates`), letters, digits and `_ . : -`; named in the owner's answer */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $name = null;
}
