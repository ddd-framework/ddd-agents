<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceAnchor;
use DDD\Domain\AI\Entities\Conversations\AIConversations;
use DDD\Infrastructure\Validation\Constraints\Choice;
use DDD\Presentation\Api\Agents\QueryOptions\DtoQueryOptionsOfApplicationClassTrait;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;
use DDD\Presentation\Base\QueryOptions\DtoQueryOptions;
use Symfony\Component\Validator\Constraints\Length;

/**
 * The conversations list. The space parameters are the history filter of the anchored spaces
 * ({@see \DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService}) and apply to the list route
 * (`listAllConversations`) only; each row's space comes with `expand=agentSpace(expand=agentSpaceChoice)`.
 */
#[DtoQueryOptions(baseEntity: AIConversations::class)]
class AIConversationsGetRequestDto extends RequestDto
{
    use DtoQueryOptionsOfApplicationClassTrait;

    /** @var int|null Only the conversations of this space */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $agentSpaceId = null;

    /** @var string|null Only the conversations of anchored spaces of this kind: SHARED, PERSONAL (RECORD is reserved) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    #[Choice(choices: AgentSpaceAnchor::KINDS)]
    public ?string $agentSpaceKind = null;

    /** @var string|null RESERVED for the record spaces: with `agentSpaceKind=RECORD`, only spaces of this record kind */
    #[Parameter(in: Parameter::QUERY, required: false)]
    #[Length(max: 64)]
    public ?string $recordKind = null;

    /** @var bool Also answer how many conversations of the history work in each space (`countsByAgentSpace`) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public bool $includeCountsByAgentSpace = false;
}
