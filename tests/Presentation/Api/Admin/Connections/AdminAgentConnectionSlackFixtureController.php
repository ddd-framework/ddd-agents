<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Admin\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAddressChoices;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Presentation\Api\Admin\Connections\AdminAgentConnectionsTrait;

/**
 * A controller that mounts the connections trait for the Slack routes of a test: the signed-in account, the host's
 * access hook (it refuses when the test says so and counts its calls), the system right and the host's choices.
 */
class AdminAgentConnectionSlackFixtureController
{
    use AdminAgentConnectionsTrait {
        AdminAgentConnectionsTrait::findAddressRightChoices as protected packageFindAddressRightChoices;
    }

    public Account $signedInAccount;

    public bool $holdsSystemRight = true;

    /** Whether the host's access hook lets the signed-in account in */
    public bool $accessAllowed = true;

    public int $accessHookCalls = 0;

    /** What the host offers as rights of a channel; null = the package default */
    public ?AgentConnectionAddressChoices $rightChoices = null;

    public bool $mayUnlink = true;

    protected function mayUnlinkChatUserFromAccount(Account $unlinkingAccount, AgentConnection $agentConnection, string $externalUserId): bool
    {
        return $this->mayUnlink;
    }

    protected function throwForbiddenUnlessConnectionsAccessAllowed(): void
    {
        $this->accessHookCalls++;
        if (!$this->accessAllowed) {
            throw new ForbiddenException('Not for this account.');
        }
    }

    protected function requireConnectionsAccount(): Account
    {
        $this->throwForbiddenUnlessConnectionsAccessAllowed();
        return $this->signedInAccount;
    }

    protected function holdsConnectionsRight(string $rightName): bool
    {
        return true;
    }

    protected function mayManageSystemConnections(Account $account): bool
    {
        return $this->holdsSystemRight;
    }

    protected function findAddressRightChoices(Account $account, AgentConnection $agentConnection): AgentConnectionAddressChoices
    {
        return $this->rightChoices ?? $this->packageFindAddressRightChoices($account, $agentConnection);
    }
}
