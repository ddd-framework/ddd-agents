<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One page of the list of inspected conversations, last activity first.
 */
class AgentInspectedConversations extends ValueObject
{
    /** @var AgentInspectedConversation[] The conversations of the page */
    public array $conversations = [];

    /** @var bool Whether a further page exists */
    public bool $hasMore = false;

    /** @var int The size of a page */
    public int $limit = 0;

    /** @var int The rows skipped before the page */
    public int $offset = 0;

    /**
     * @return int[] The ids of the conversations of the page
     */
    public function getConversationIds(): array
    {
        $conversationIds = [];
        foreach ($this->conversations as $agentInspectedConversation) {
            $conversationIds[] = $agentInspectedConversation->aiConversationId;
        }
        return $conversationIds;
    }

    /**
     * @return int[] The distinct accounts of the page
     */
    public function getAccountIds(): array
    {
        $accountIds = [];
        foreach ($this->conversations as $agentInspectedConversation) {
            if ($agentInspectedConversation->accountId !== null) {
                $accountIds[$agentInspectedConversation->accountId] = $agentInspectedConversation->accountId;
            }
        }
        return array_values($accountIds);
    }

    /**
     * @return int[] The distinct agent spaces of the page
     */
    public function getAgentSpaceIds(): array
    {
        $agentSpaceIds = [];
        foreach ($this->conversations as $agentInspectedConversation) {
            if ($agentInspectedConversation->agentSpaceId !== null) {
                $agentSpaceIds[$agentInspectedConversation->agentSpaceId] = $agentInspectedConversation->agentSpaceId;
            }
        }
        return array_values($agentSpaceIds);
    }
}
