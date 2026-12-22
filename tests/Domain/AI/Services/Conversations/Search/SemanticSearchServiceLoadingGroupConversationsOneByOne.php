<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Search;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\SemanticSearchService;

/**
 * A host's search service that overrides the read of one group's conversation (the override point before the groups
 * were read together): no database. The ids it was asked for are recorded.
 */
class SemanticSearchServiceLoadingGroupConversationsOneByOne extends SemanticSearchService
{
    /** @var int[] */
    public array $loadedConversationIds = [];

    protected function loadConversationForGroup(int $conversationId): ?AIConversation
    {
        $this->loadedConversationIds[] = $conversationId;
        if ($conversationId > 100) {
            return null;
        }
        $conversation = new AIConversation();
        $conversation->id = $conversationId;
        return $conversation;
    }
}
