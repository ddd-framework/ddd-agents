<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;

use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectLabels;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectedConversations;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * One page of the inspected agent conversations, last activity first, with the figures of each conversation's tree and
 * the application's labels of the accounts and agent spaces of the page.
 */
class AdminAgentConversationsGetResponseDto extends RestResponseDto
{
    /** @var AgentInspectedConversations The conversations of the page (its elements) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentInspectedConversations $conversations;

    /** @var bool Whether a further page exists */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public bool $hasMore = false;

    /** @var int The size of a page */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public int $limit = 0;

    /** @var int Conversations skipped before the page */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public int $offset = 0;

    /** @var AgentInspectLabels The labels of the accounts of the page (empty when the application supplies none) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentInspectLabels $accountLabels;

    /** @var AgentInspectLabels The labels of the agent spaces of the page (empty when the application supplies none) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentInspectLabels $agentSpaceLabels;
}
