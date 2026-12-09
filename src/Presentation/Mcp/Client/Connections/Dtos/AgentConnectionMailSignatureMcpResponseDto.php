<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Connections\Dtos;

use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignatureDesigns;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignatureVariants;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The result of a signature tool: the address, where its signature lives, the current state, and per tool the derived
 * variants, the designs or the step's outcome. Since 0.43.0.
 */
class AgentConnectionMailSignatureMcpResponseDto extends AgentConnectionResultMcpResponseDto
{
    /** @var string The send-as address */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public string $address = '';

    /** @var string|null GMAIL or MANAGED: where the signature is stored now (null: none yet) */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $source = null;

    /** @var bool The signature can be set in the provider (Gmail with the signature permission) */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public bool $canSetAtProvider = false;

    /** @var string|null The current signature as text (null: none) */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $currentSignatureText = null;

    /** @var int|null The current version number */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?int $currentVersionNumber = null;

    /** @var bool The package appends it to the agent's mails from this address */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public bool $isAutoAppendEnabled = false;

    /** @var string|null The provider's own signature as text (Gmail "Send mail as"); null: none or no provider signatures */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $providerSignatureText = null;

    /** @var AgentConnectionMailSignatureVariants deriveMailSignature: the closing blocks of the sent mails, newest first */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public AgentConnectionMailSignatureVariants $variants;

    /** @var string[] What the proposed variant lacks and no sent mail carries ("phone number"): not found, never filled in */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public array $notFound = [];

    /** @var AgentConnectionMailSignatureDesigns proposeMailSignatureDesign: the filled layouts */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public AgentConnectionMailSignatureDesigns $designs;

    public function __construct()
    {
        parent::__construct();
        $this->variants = new AgentConnectionMailSignatureVariants();
        $this->designs = new AgentConnectionMailSignatureDesigns();
    }
}
