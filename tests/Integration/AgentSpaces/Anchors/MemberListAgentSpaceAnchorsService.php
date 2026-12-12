<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\AgentSpaces\Anchors;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService;
use DDD\Domain\Common\Entities\Accounts\Account;

/**
 * An application's anchors service whose shared audience is a fixed list of accounts (its internal admins), none of
 * them a reader of every row; it can miss its first lookup of a personal space, as a second process does that starts
 * at the same moment.
 */
class MemberListAgentSpaceAnchorsService extends AgentSpaceAnchorsService
{
    /** @var int[] The accounts of the shared audience */
    public array $memberAccountIds = [];

    /** @var bool The next lookup of a personal space answers "none" once (the race of two first starts) */
    public bool $missNextPersonalLookup = false;

    public function isAccountMemberOfSharedAudience(Account $account, string $sharedAudienceKey): bool
    {
        return isset($account->id) && in_array((int)$account->id, $this->memberAccountIds, true);
    }

    public function findPersonalAgentSpaceOfAccount(Account $account, bool $useEntityRegistryCache = true): ?AgentSpace
    {
        if ($this->missNextPersonalLookup) {
            $this->missNextPersonalLookup = false;
            return null;
        }
        return parent::findPersonalAgentSpaceOfAccount($account, $useEntityRegistryCache);
    }
}
