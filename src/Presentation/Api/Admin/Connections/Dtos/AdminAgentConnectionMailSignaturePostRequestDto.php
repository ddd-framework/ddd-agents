<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * A person's change of a mail signature in the admin section "Signature": set (by hand or from a layout), revert,
 * switch auto-append, load from Gmail, send a test mail to the own address. Since 0.43.0.
 */
class AdminAgentConnectionMailSignaturePostRequestDto extends RequestDto
{
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $connectionId;

    /** @var string The send-as address */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $address = '';

    /** @var string|null GMAIL or MANAGED; omitted = GMAIL where it can be set there, else MANAGED */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $source = null;

    /** @var string|null Set by hand: the HTML form (sanitised; scripts, forms and remote frames removed) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $html = null;

    /** @var string|null Set by hand: the text form; omitted = the visible text of `html` */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $text = null;

    /** @var string|null Set from a layout: PLAIN, LOGO_LEFT or COLOR_BAR (with `lines`) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $layout = null;

    /** @var string[] Set from a layout: the lines */
    #[Parameter(in: Parameter::BODY, required: false)]
    public array $lines = [];

    /** @var string|null #rrggbb */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $accentColor = null;

    /** @var string|null The https address of a public logo picture */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $logoPublicUrl = null;

    /** @var int|null Revert: the version number to restore */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?int $versionNumber = null;

    /** @var bool|null Settings: append automatically */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?bool $isAutoAppendEnabled = null;
}
