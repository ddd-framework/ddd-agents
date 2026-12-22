<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\AgentSpaces\WorkingContexts;

use DDD\Domain\AI\Services\Conversations\AgentConversationRecallService;
use DDD\Domain\Common\Entities\Accounts\Account;

/**
 * A host whose searchable-spaces hook lists spaces by an account-hierarchy rule: it may name the personal space of
 * another account (a sub-account's personal space is "owned" below the parent). The package must never let that space
 * authorize a search or a read.
 */
class HostSearchableSpacesAgentConversationRecallService extends AgentConversationRecallService
{
    /** @var int[] The spaces the host hook answers for every account */
    public array $searchableAgentSpaceIds = [];

    public function findSearchableAgentSpaceIds(Account $account): array
    {
        return $this->searchableAgentSpaceIds;
    }
}
