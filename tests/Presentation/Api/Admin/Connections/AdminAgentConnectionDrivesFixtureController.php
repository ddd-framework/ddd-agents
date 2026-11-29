<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Admin\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectLabel;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectLabels;
use DDD\Domain\AI\Services\Connections\Adapters\DriveAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Presentation\Api\Admin\Connections\AdminAgentConnectionDrivesTrait;
use DDD\Presentation\Api\Admin\Connections\AdminAgentConnectionsTrait;

/**
 * A controller that mounts the connection traits with the gates of a test: the signed-in account, whether it holds
 * the right to manage its own connections and the system right, labels of spaces and accounts, and the fake drive.
 */
class AdminAgentConnectionDrivesFixtureController
{
    use AdminAgentConnectionsTrait, AdminAgentConnectionDrivesTrait {
        AdminAgentConnectionDrivesTrait::supportedDriveSearchFiltersOf as protected packageSupportedDriveSearchFiltersOf;
    }

    public Account $signedInAccount;

    public bool $holdsOwnConnectionsRight = true;

    public bool $holdsSystemRight = false;

    /** @var string[]|null What the extension point of the search filters answers; `null` = the package default (the adapter's) */
    public ?array $supportedSearchFilters = [];

    /** Whether the connection's provider counts as a drive (the package reads it from the configuration) */
    public bool $isDrive = true;

    protected function supportedDriveSearchFiltersOf(AgentConnection $agentConnection): array
    {
        return $this->supportedSearchFilters ?? $this->packageSupportedDriveSearchFiltersOf($agentConnection);
    }

    protected function isDriveConnection(AgentConnection $agentConnection): bool
    {
        return $this->isDrive;
    }

    protected function requireConnectionsAccount(): Account
    {
        return $this->signedInAccount;
    }

    protected function holdsConnectionsRight(string $rightName): bool
    {
        return $this->holdsOwnConnectionsRight;
    }

    protected function mayManageSystemConnections(Account $account): bool
    {
        return $this->holdsSystemRight;
    }

    protected function requireConnectionDriveAdapter(AgentConnection $agentConnection): DriveAgentConnectionAdapter
    {
        return new FakeAgentConnectionAdapter();
    }

    protected function findAgentSpaceLabelsOfDriveRoots(Account $account, array $agentSpaceIds): AgentInspectLabels
    {
        $agentInspectLabels = new AgentInspectLabels();
        foreach ($agentSpaceIds as $agentSpaceId) {
            $agentInspectLabel = AgentInspectLabel::of($agentSpaceId, 'Space ' . $agentSpaceId);
            $agentInspectLabels->add($agentInspectLabel);
        }
        return $agentInspectLabels;
    }

    protected function findAccountLabelsOfDriveRoots(Account $account, array $accountIds): AgentInspectLabels
    {
        $agentInspectLabels = new AgentInspectLabels();
        foreach ($accountIds as $accountId) {
            $agentInspectLabel = AgentInspectLabel::of($accountId, 'Person ' . $accountId);
            $agentInspectLabels->add($agentInspectLabel);
        }
        return $agentInspectLabels;
    }
}
