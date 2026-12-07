<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The people of a Slack workspace, each once by its id
 *
 * @property AgentConnectionSlackUser[] $elements
 * @method AgentConnectionSlackUser[] getElements()
 * @method AgentConnectionSlackUser|null first()
 */
class AgentConnectionSlackUsers extends ObjectSet
{
    public function findByUserId(string $userId): ?AgentConnectionSlackUser
    {
        $agentConnectionSlackUser = $this->getByUniqueKey(AgentConnectionSlackUser::uniqueKeyStatic($userId));
        return $agentConnectionSlackUser instanceof AgentConnectionSlackUser ? $agentConnectionSlackUser : null;
    }

    /** Linked people first, then by name (case-insensitive) */
    public function sortLinkedFirstByName(): static
    {
        $this->sort(static fn (AgentConnectionSlackUser $first, AgentConnectionSlackUser $second): int => [$first->accountLinkId === null, mb_strtolower($first->name), $first->userId]
            <=> [$second->accountLinkId === null, mb_strtolower($second->name), $second->userId]);
        return $this;
    }
}
