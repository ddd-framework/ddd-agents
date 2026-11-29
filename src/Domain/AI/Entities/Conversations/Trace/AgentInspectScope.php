<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What an inspect request may read, decided by the application's controller for the signed-in account and the
 * request's own filters (a client, a site, a campaign resolved to agent spaces).
 */
class AgentInspectScope extends ValueObject
{
    /** @var int[]|null The agent spaces the request reads; null = every space */
    public ?array $agentSpaceIds = null;

    /** @var bool Whether conversations at account level (without a space) are read as well */
    public bool $includesAccountLevelConversations = true;

    /** @var int[]|null The accounts the request reads; null = every account */
    public ?array $accountIds = null;

    /** @return static A scope that reads everything */
    public static function unrestricted(): static
    {
        return new static();
    }

    /**
     * Narrows `$agentInspectFilters` to this scope: the spaces and the accounts are intersected with the ones the
     * filters name already.
     *
     * @param AgentInspectFilters $agentInspectFilters
     * @return void
     */
    public function applyToFilters(AgentInspectFilters $agentInspectFilters): void
    {
        if ($this->agentSpaceIds !== null) {
            $agentInspectFilters->agentSpaceIds = $agentInspectFilters->agentSpaceIds === null
                ? array_values($this->agentSpaceIds)
                : array_values(array_intersect($agentInspectFilters->agentSpaceIds, $this->agentSpaceIds));
            $agentInspectFilters->includesAccountLevelConversations = $agentInspectFilters->includesAccountLevelConversations && $this->includesAccountLevelConversations;
        }
        if ($this->accountIds !== null) {
            $agentInspectFilters->accountIds = $agentInspectFilters->accountIds === null
                ? array_values($this->accountIds)
                : array_values(array_intersect($agentInspectFilters->accountIds, $this->accountIds));
        }
    }

    /**
     * Whether a conversation of account `$accountId` in space `$agentSpaceId` lies inside the scope.
     *
     * @param int|null $accountId
     * @param int|null $agentSpaceId
     * @return bool
     */
    public function containsConversationOf(?int $accountId, ?int $agentSpaceId): bool
    {
        if ($this->accountIds !== null && ($accountId === null || !in_array($accountId, $this->accountIds, true))) {
            return false;
        }
        if ($this->agentSpaceIds === null) {
            return true;
        }
        if ($agentSpaceId === null) {
            return $this->includesAccountLevelConversations;
        }
        return in_array($agentSpaceId, $this->agentSpaceIds, true);
    }
}
