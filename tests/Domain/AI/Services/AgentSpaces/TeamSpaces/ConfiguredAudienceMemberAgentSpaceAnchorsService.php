<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\AgentSpaces\TeamSpaces;

use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceDescription;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use RuntimeException;

/**
 * An anchors service whose hooks answer from lists: the members of the configured audience (the old hook only), or the
 * audience keys per account (the new hook), a description per key, and hooks that throw.
 */
class ConfiguredAudienceMemberAgentSpaceAnchorsService extends AgentSpaceAnchorsService
{
    /** @var int[] The members of the configured audience (asked by the default of the keys hook) */
    public array $memberAccountIds = [];

    /** @var array<int, mixed[]>|null The answer of the keys hook per account; null = the package's default */
    public ?array $audienceKeysByAccountId = null;

    /** @var bool The keys hook throws */
    public bool $keysHookThrows = false;

    /** @var array<string, AgentSpaceDescription> The description per audience key; missing = the package's default */
    public array $descriptionsByAudienceKey = [];

    /** @var bool The description hook throws */
    public bool $descriptionHookThrows = false;

    public function isAccountMemberOfSharedAudience(Account $account, string $sharedAudienceKey): bool
    {
        return isset($account->id) && in_array((int)$account->id, $this->memberAccountIds, true);
    }

    public function findSharedAudienceKeysOfAccount(Account $account): array
    {
        if ($this->keysHookThrows) {
            throw new RuntimeException('the membership service is down');
        }
        if ($this->audienceKeysByAccountId === null) {
            return parent::findSharedAudienceKeysOfAccount($account);
        }
        return $this->audienceKeysByAccountId[(int)$account->id] ?? [];
    }

    public function describeSharedAgentSpaceOfAccount(Account $account, string $sharedAudienceKey): AgentSpaceDescription
    {
        if ($this->descriptionHookThrows) {
            throw new RuntimeException('the customer service is down');
        }
        return $this->descriptionsByAudienceKey[$sharedAudienceKey] ?? parent::describeSharedAgentSpaceOfAccount($account, $sharedAudienceKey);
    }

    /** Muted: the unit tests read no issues log */
    protected function logWarning(\Throwable $throwable): void
    {
    }
}
