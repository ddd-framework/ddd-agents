<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Agents\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;
use Symfony\Component\Validator\Constraints\NotBlank;

/** Input of `switchConversationModel`: the model the owner asked for. */
class AgentConversationModelSwitchRequestDto extends RequestDto
{
    /** @var string The model as the owner named it: its full name or a short form ("Opus", "Sol", "Luna") */
    #[Parameter(in: Parameter::BODY, required: true)]
    #[NotBlank]
    public string $modelName = '';

    /**
     * @var string|null The rest of the owner's request that should run on the new model ("baue eine Präsentation für
     * den Kunden xy"), in the owner's words; empty when the owner only asked for the switch
     */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $restOfRequest = null;
}
