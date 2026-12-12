<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceConversationsFilter;
use DDD\Domain\AI\Entities\Conversations\AIConversations;
use DDD\Infrastructure\Validation\Constraints\Choice;
use DDD\Presentation\Api\Agents\QueryOptions\DtoQueryOptionsOfApplicationClassTrait;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;
use DDD\Presentation\Base\QueryOptions\DtoQueryOptions;
use Symfony\Component\Validator\Constraints\Length;

/**
 * The conversations list (the history). Root conversations only unless `includeDelegatedConversations`, no eval run
 * unless `includeEvalRunConversations`. The space
 * parameters are the history filter of the anchored spaces ({@see AgentSpaceConversationsFilter},
 * {@see \DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService}) and apply to the list route
 * (`listAllConversations`) only; each row's space comes with `expand=agentSpace(expand=agentSpaceChoice)`. The answer
 * carries `totalCount` (the rows of the filter without a page) and, on request, the counts of the history chips.
 */
#[DtoQueryOptions(baseEntity: AIConversations::class)]
class AIConversationsGetRequestDto extends RequestDto
{
    use DtoQueryOptionsOfApplicationClassTrait;

    /** @var int|null Only the conversations of this space */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $agentSpaceId = null;

    /**
     * @var string|null Only the conversations of this history kind: SHARED (the shared spaces of the caller's audiences),
     * PERSONAL (the caller's own conversations in its personal space and without a space), ALL (both); RECORD is reserved
     */
    #[Parameter(in: Parameter::QUERY, required: false)]
    #[Choice(choices: AgentSpaceConversationsFilter::HISTORY_KINDS)]
    public ?string $agentSpaceKind = null;

    /** @var string|null RESERVED for the record spaces: with `agentSpaceKind=RECORD`, only spaces of this record kind */
    #[Parameter(in: Parameter::QUERY, required: false)]
    #[Length(max: 64)]
    public ?string $recordKind = null;

    /** @var bool Also list the sub-agents' (delegated) conversations; default: root conversations only */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public bool $includeDelegatedConversations = false;

    /** @var bool Also list and count the eval-run conversations (`runSettings.evalRun`, e.g. of `app:agent:eval-suite`); default: left out */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public bool $includeEvalRunConversations = false;

    /** @var bool Also answer how many root conversations of the history work in each space (`countsByAgentSpace`) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public bool $includeCountsByAgentSpace = false;

    /** @var bool Also answer the counts of the history chips SHARED, PERSONAL and ALL (`countsByAgentSpaceKind`) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public bool $includeCountsByAgentSpaceKind = false;
}
