<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The answer of `proposeConnectionPermission`: what holds here, the smallest level that is enough, which way was
 * offered (a connection "for the agent", the owner's button, a question to the owner) and what the agent says next.
 */
class AgentConnectionPermissionProposeMcpResponseDto extends RestResponseDto
{
    public const string PROPOSAL_NONE_NEEDED = 'NONE_NEEDED';
    public const string PROPOSAL_USE_AGENT_CONNECTION = 'USE_AGENT_CONNECTION';
    public const string PROPOSAL_OWNER_BUTTON = 'OWNER_BUTTON';
    public const string PROPOSAL_ASKED_OWNER = 'ASKED_OWNER';
    public const string PROPOSAL_OWNER_NOT_REACHABLE = 'OWNER_NOT_REACHABLE';
    public const string PROPOSAL_APPLICATION_CEILING = 'APPLICATION_CEILING';

    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public string $proposal = self::PROPOSAL_NONE_NEEDED;

    /** @var string The level that holds here now */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public string $effectiveLevel = 'OFF';

    /** @var string The smallest level that is enough for the step */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public string $proposedLevel = 'READ';

    /** @var int|null The connection "for the agent" to use instead */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?int $agentConnectionId = null;

    /** @var string What happened and what to tell the person, as facts */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public string $note = '';
}
