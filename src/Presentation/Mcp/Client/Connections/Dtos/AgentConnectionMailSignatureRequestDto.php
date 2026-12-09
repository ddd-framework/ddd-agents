<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The arguments of the signature tools (deriveMailSignature, proposeMailSignatureDesign, setMailSignature). Since 0.43.0.
 */
class AgentConnectionMailSignatureRequestDto extends RequestDto
{
    /** @var string|null The connection by its name or id (listConnections); omitted = the only or default one */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $connection = null;
    /** @var string|null The send-as address; omitted = the connection's own address */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $address = null;
    /**
     * @var string[] The signature lines, each a line of a sent mail, the provider's signature or text the owner gave
     *     (then also in `ownerGivenLines`); never invented
     */
    #[Parameter(in: Parameter::BODY, required: false)]
    public array $lines = [];
    /** @var string[] Lines the owner gave in this conversation (a new phone number, a title) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public array $ownerGivenLines = [];
    /** @var string|null PLAIN, LOGO_LEFT or COLOR_BAR (setMailSignature; default PLAIN) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $layout = null;
    /** @var string[] The layouts to design (proposeMailSignatureDesign); empty = every layout that fits */
    #[Parameter(in: Parameter::BODY, required: false)]
    public array $layouts = [];
    /** @var string|null The brand colour, #rrggbb */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $accentColor = null;
    /** @var string|null A logo picture: a drive path or file reference (embedded in the agent's mails) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $logoFileReference = null;
    /** @var string|null The https address of a public logo picture (needed for a signature stored in Gmail) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $logoPublicUrl = null;
    /** @var string|null GMAIL (stored in Gmail) or MANAGED (stored with the connection); omitted = GMAIL where it can be set there */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $source = null;
    /** @var int|null setMailSignature: restore this earlier version number instead of new lines */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?int $revertToVersionNumber = null;
    /** @var int deriveMailSignature: how many sent mails to read (5 to 100; default from the configuration, 40) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public int $maximumMails = 0;
}
