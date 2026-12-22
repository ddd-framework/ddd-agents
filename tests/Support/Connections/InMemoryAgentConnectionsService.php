<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAccountLinks;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAddresses;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermissions;
use DDD\Domain\AI\Entities\Connections\AgentConnectionRelease;
use DDD\Domain\AI\Entities\Connections\AgentConnectionReleases;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Services\Connections\Adapters\OAuthAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;

/** The connections service on in-memory releases, permissions, memberships and one OAuth adapter (no database) */
class InMemoryAgentConnectionsService extends AgentConnectionsService
{
    public AgentConnectionReleases $releases;

    public AgentConnectionPermissions $permissions;

    /** The addresses (channels, mailboxes) of the connection under test */
    public AgentConnectionAddresses $addresses;

    /** The links of chat users to accounts of the connection under test */
    public AgentConnectionAccountLinks $accountLinks;

    /** @var array<int, int[]> account id => the spaces it is a member of */
    public array $memberAgentSpaceIdsByAccountId = [];

    public ?OAuthAgentConnectionAdapter $oAuthAdapter = null;

    /** @var AgentConnection[] by id */
    public array $connectionsById = [];

    /** @var int[] the conversations others read (every other conversation is read by its owner alone) */
    public array $conversationIdsReadByOthers = [];

    /** @var array<string, string> the application's `capabilityLevelCeilings` of the test (capability => highest level) */
    public array $capabilityLevelCeilings = [];

    /** Whether the host forbids the owner's explicit request ({@see mayUseOnOwnerRequest()}) in this test */
    public bool $forbidsOwnerRequest = false;

    public function __construct()
    {
        $this->releases = new AgentConnectionReleases();
        $this->permissions = new AgentConnectionPermissions();
        $this->addresses = new AgentConnectionAddresses();
        $this->accountLinks = new AgentConnectionAccountLinks();
    }

    public function findAccountLinksOfConnection(AgentConnection $agentConnection): AgentConnectionAccountLinks
    {
        return $this->accountLinks;
    }

    public function findAddressesOfConnection(AgentConnection $agentConnection): AgentConnectionAddresses
    {
        return $this->addresses;
    }

    public function findConfiguredAddressesOfConnection(AgentConnection $agentConnection): array
    {
        $externalAddresses = [];
        foreach ($this->addresses->getElements() as $agentConnectionAddress) {
            $externalAddresses[] = (string)$agentConnectionAddress->externalAddress;
        }
        return $externalAddresses;
    }

    public function findIgnoringRights(int $agentConnectionId): ?AgentConnection
    {
        return $this->connectionsById[$agentConnectionId] ?? null;
    }

    /** @var string[] the texts of the recorded setting changes, in order */
    public array $recordedSettingChanges = [];

    public function findActiveReleasesOfConnection(AgentConnection $agentConnection): AgentConnectionReleases
    {
        $activeReleases = new AgentConnectionReleases();
        foreach ($this->releases->getElements() as $agentConnectionRelease) {
            if ($agentConnectionRelease->isActive()) {
                $activeReleases->add($agentConnectionRelease);
            }
        }
        return $activeReleases;
    }

    public function findActiveReleasesOfEveryConnection(?int $agentConnectionId = null): AgentConnectionReleases
    {
        $activeReleases = new AgentConnectionReleases();
        foreach ($this->releases->getElements() as $agentConnectionRelease) {
            if ($agentConnectionRelease->isActive() && ($agentConnectionId === null || (int)$agentConnectionRelease->agentConnectionId === $agentConnectionId)) {
                $activeReleases->add($agentConnectionRelease);
            }
        }
        return $activeReleases;
    }

    /** @return AgentConnectionRelease|null the active release of the connection to one space */
    public function findActiveReleaseToAgentSpace(int $agentSpaceId): ?AgentConnectionRelease
    {
        foreach ($this->releases->getElements() as $agentConnectionRelease) {
            if ($agentConnectionRelease->isActive() && (int)$agentConnectionRelease->agentSpaceId === $agentSpaceId) {
                return $agentConnectionRelease;
            }
        }
        return null;
    }

    public function findActiveAccountSpacesReleases(?array $grantedByAccountIds = null): AgentConnectionReleases
    {
        $activeReleases = new AgentConnectionReleases();
        foreach ($this->releases->getElements() as $agentConnectionRelease) {
            if ($agentConnectionRelease->isActive() && $agentConnectionRelease->isToAccountSpaces()
                && ($grantedByAccountIds === null || in_array((int)$agentConnectionRelease->grantedByAccountId, $grantedByAccountIds, true))) {
                $activeReleases->add($agentConnectionRelease);
            }
        }
        return $activeReleases;
    }

    protected function findActiveAccountSpacesReleaseById(int $agentConnectionReleaseId): ?AgentConnectionRelease
    {
        foreach ($this->releases->getElements() as $agentConnectionRelease) {
            if ($agentConnectionRelease->isActive() && $agentConnectionRelease->isToAccountSpaces() && (int)$agentConnectionRelease->id === $agentConnectionReleaseId) {
                return $agentConnectionRelease;
            }
        }
        return null;
    }

    public function findActiveReleasesToAgentSpace(int $agentSpaceId): AgentConnectionReleases
    {
        $activeReleases = new AgentConnectionReleases();
        foreach ($this->releases->getElements() as $agentConnectionRelease) {
            if ($agentConnectionRelease->isActive() && (int)$agentConnectionRelease->agentSpaceId === $agentSpaceId) {
                $activeReleases->add($agentConnectionRelease);
            }
        }
        return $activeReleases;
    }

    protected function persistRelease(AgentConnectionRelease $agentConnectionRelease): void
    {
        if (!isset($agentConnectionRelease->id)) {
            $agentConnectionRelease->id = 1000 + $this->releases->count();
        }
        if (!$this->releases->contains($agentConnectionRelease)) {
            $this->releases->add($agentConnectionRelease);
        }
    }

    protected function recordSettingChange(AgentConnection $agentConnection, string $operation, int $accountId, string $text): void
    {
        $this->recordedSettingChanges[] = $text;
    }

    public function mayUseOnOwnerRequest(AgentConnection $agentConnection, string $capability, string $operation, AgentConnectionReach $agentConnectionReach, int $accountId): bool
    {
        return !$this->forbidsOwnerRequest && parent::mayUseOnOwnerRequest($agentConnection, $capability, $operation, $agentConnectionReach, $accountId);
    }

    public function findHighestAllowedLevel(AgentConnection $agentConnection, string $capability): string
    {
        return AgentConnectionsConfiguration::fromArray(['capabilityLevelCeilings' => $this->capabilityLevelCeilings])->getCapabilityLevelCeiling($capability, (string)$agentConnection->provider);
    }

    public function findPermissionsOfConnection(AgentConnection $agentConnection): AgentConnectionPermissions
    {
        return $this->permissions;
    }

    /** @var int[] The connections that are their owner's standard account of every capability (the permissions are shared here) */
    public array $ownerMainConnectionIds = [];

    public function isOwnerMainOfCapability(AgentConnection $agentConnection, string $capability): bool
    {
        return in_array((int)($agentConnection->id ?? 0), $this->ownerMainConnectionIds, true);
    }

    public function isOwnerMainOfAnyCapability(AgentConnection $agentConnection): bool
    {
        return in_array((int)($agentConnection->id ?? 0), $this->ownerMainConnectionIds, true);
    }

    public function isConversationReadByOthers(int $aIConversationId, AgentConnection $agentConnection): bool
    {
        return in_array($aIConversationId, $this->conversationIdsReadByOthers, true);
    }

    public function isSharedChatThread(int $aIConversationId): bool
    {
        return false;
    }

    public function isAccountMemberOfAgentSpace(int $accountId, int $agentSpaceId): bool
    {
        return in_array($agentSpaceId, $this->memberAgentSpaceIdsByAccountId[$accountId] ?? [], true);
    }

    protected function findOAuthAdapterOfConnection(AgentConnection $agentConnection): ?OAuthAgentConnectionAdapter
    {
        return $this->oAuthAdapter;
    }

    protected function invalidateReadCache(AgentConnection $agentConnection): void
    {
    }
}
