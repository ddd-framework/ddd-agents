<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * One page of the list of inspected conversations, last activity first: the conversations of the page are the elements
 * of the set.
 *
 * @property AgentInspectedConversation[] $elements
 * @method AgentInspectedConversation[] getElements()
 * @method AgentInspectedConversation|null first()
 * @method AgentInspectedConversation|null getByUniqueKey(string $uniqueKey)
 */
class AgentInspectedConversations extends ObjectSet
{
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
        foreach ($this->getElements() as $agentInspectedConversation) {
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
        foreach ($this->getElements() as $agentInspectedConversation) {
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
        foreach ($this->getElements() as $agentInspectedConversation) {
            if ($agentInspectedConversation->agentSpaceId !== null) {
                $agentSpaceIds[$agentInspectedConversation->agentSpaceId] = $agentInspectedConversation->agentSpaceId;
            }
        }
        return array_values($agentSpaceIds);
    }
}
