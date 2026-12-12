<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceConversationsFilter;
use DDD\Infrastructure\Validation\Constraints\Choice;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * OVERALL "search all my chats": semantic search across ALL of the owner's
 * conversations, results GROUPED by conversation. Hybrid recall (message embeddings + RAPTOR compaction-node
 * summaries) tightened by the LLM reranker; account-scoped by the read-rights layer. `agentSpaceId` / `agentSpaceKind`
 * keep the search to the conversations of the history filter of the list (root conversations; SHARED and ALL include
 * the colleagues' conversations of the caller's shared spaces), inside the queries; with a history filter no eval-run
 * conversation is searched unless `includeEvalRunConversations` (which alone also sets a filter).
 */
class AIConversationSearchGetRequestDto extends RequestDto
{
    /** @var string The free-text search query. */
    #[Parameter(in: Parameter::QUERY, required: true)]
    public string $query = '';

    /** @var int|null Max conversations (groups) to return. */
    #[Parameter(in: Parameter::QUERY)]
    public ?int $limit = null;

    /** @var int|null Excerpt size per hit in characters (0 = full message text). */
    #[Parameter(in: Parameter::QUERY)]
    public ?int $excerptChars = null;

    /** @var int|null Only the conversations of this space */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?int $agentSpaceId = null;

    /**
     * @var string|null Only the conversations of this history kind, as the conversations list: SHARED, PERSONAL (own,
     * personal space and without a space), ALL (both); RECORD is reserved
     */
    #[Parameter(in: Parameter::QUERY, required: false)]
    #[Choice(choices: AgentSpaceConversationsFilter::HISTORY_KINDS)]
    public ?string $agentSpaceKind = null;

    /** @var bool Also search the eval-run conversations (`runSettings.evalRun`), as the list with the same flag; default: left out */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public bool $includeEvalRunConversations = false;
}
