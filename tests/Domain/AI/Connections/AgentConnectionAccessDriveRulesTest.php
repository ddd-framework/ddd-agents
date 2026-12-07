<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionRelease;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundaries;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundary;
use DDD\Domain\AI\Services\Connections\AgentConnectionAccess;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * Drive rule roots (all shared drives, whole account) are resolved to item ids before the boundaries of the
 * connection and of a release are intersected; callers only see item ids, and a rule that resolves to nothing
 * allows nothing.
 */
class AgentConnectionAccessDriveRulesTest extends UnitTestCase
{
    protected const string ALL_SHARED_DRIVES = 'ALL_SHARED_DRIVES';
    protected const string WHOLE_ACCOUNT = 'WHOLE_ACCOUNT';
    protected const string MY_DRIVE = 'MY_DRIVE';

    public function testARuleOfTheConnectionIsResolvedToTheIdsOfItsSharedDrives(): void
    {
        $agentConnection = $this->buildConnection(AgentConnectionScopeBoundary::of(AgentConnectionScopeBoundary::KIND_FOLDER_RULE, self::ALL_SHARED_DRIVES));
        $agentConnectionAccess = $this->buildOwnerAccess([self::ALL_SHARED_DRIVES => ['drive-1', 'drive-2']]);
        self::assertSame(['drive-1', 'drive-2'], $agentConnectionAccess->getAllowedBoundaryValues($agentConnection, AgentConnectionScopeBoundary::KIND_FOLDER));
    }

    public function testFolderRootsAndARuleTogetherAllowBothWithoutDuplicates(): void
    {
        $agentConnection = $this->buildConnection(
            AgentConnectionScopeBoundary::of(AgentConnectionScopeBoundary::KIND_FOLDER, 'folder-a'),
            AgentConnectionScopeBoundary::of(AgentConnectionScopeBoundary::KIND_FOLDER, 'drive-1'),
            AgentConnectionScopeBoundary::of(AgentConnectionScopeBoundary::KIND_FOLDER_RULE, self::WHOLE_ACCOUNT),
        );
        $agentConnectionAccess = $this->buildOwnerAccess([self::WHOLE_ACCOUNT => ['my-drive', 'drive-1']]);
        self::assertSame(['folder-a', 'drive-1', 'my-drive'], $agentConnectionAccess->getAllowedBoundaryValues($agentConnection, AgentConnectionScopeBoundary::KIND_FOLDER));
    }

    public function testARuleThatResolvesToNothingAllowsNothingInsteadOfEverything(): void
    {
        $agentConnection = $this->buildConnection(AgentConnectionScopeBoundary::of(AgentConnectionScopeBoundary::KIND_FOLDER_RULE, self::ALL_SHARED_DRIVES));
        $agentConnectionAccess = $this->buildOwnerAccess([]);
        self::assertSame([], $agentConnectionAccess->getAllowedBoundaryValues($agentConnection, AgentConnectionScopeBoundary::KIND_FOLDER));
    }

    public function testAReleaseWithOnlyARuleIntersectsWithTheConnectionsFolders(): void
    {
        $agentConnection = $this->buildConnection(
            AgentConnectionScopeBoundary::of(AgentConnectionScopeBoundary::KIND_FOLDER, 'folder-a'),
            AgentConnectionScopeBoundary::of(AgentConnectionScopeBoundary::KIND_FOLDER, 'drive-2'),
        );
        $agentConnectionRelease = AgentConnectionRelease::newInstance();
        $agentConnectionRelease->id = 7;
        $agentConnectionRelease->agentSpaceId = 13;
        $agentConnectionRelease->scopeBoundaries = AgentConnectionScopeBoundaries::ofBoundaries(AgentConnectionScopeBoundary::of(AgentConnectionScopeBoundary::KIND_FOLDER_RULE, self::ALL_SHARED_DRIVES));
        $agentConnectionAccess = TestDriveRulesAgentConnectionAccess::throughRelease($agentConnectionRelease);
        $agentConnectionAccess->resolvedItemIdsByRule = [self::ALL_SHARED_DRIVES => ['drive-1', 'drive-2']];
        self::assertSame(['drive-2'], $agentConnectionAccess->getAllowedBoundaryValues($agentConnection, AgentConnectionScopeBoundary::KIND_FOLDER));
    }

    public function testMyDriveReachesTheOwnDriveThroughAWholeShareButNotThroughSingleReleasedFolders(): void
    {
        $agentConnection = $this->buildConnection(
            AgentConnectionScopeBoundary::of(AgentConnectionScopeBoundary::KIND_FOLDER, 'folder-a'),
            AgentConnectionScopeBoundary::of(AgentConnectionScopeBoundary::KIND_FOLDER_RULE, self::MY_DRIVE),
        );
        $resolvedItemIdsByRule = [self::MY_DRIVE => ['my-drive']];
        self::assertSame(['folder-a', 'my-drive'], $this->buildOwnerAccess($resolvedItemIdsByRule)->getAllowedBoundaryValues($agentConnection, AgentConnectionScopeBoundary::KIND_FOLDER), 'the owner');

        $wholeShare = AgentConnectionRelease::newInstance();
        $wholeShare->id = 8;
        $wholeShare->agentSpaceId = 13;
        $throughWholeShare = TestDriveRulesAgentConnectionAccess::throughRelease($wholeShare);
        $throughWholeShare->resolvedItemIdsByRule = $resolvedItemIdsByRule;
        self::assertSame(['folder-a', 'my-drive'], $throughWholeShare->getAllowedBoundaryValues($agentConnection, AgentConnectionScopeBoundary::KIND_FOLDER), 'a share the host allowed');

        $foldersOnly = AgentConnectionRelease::newInstance();
        $foldersOnly->id = 9;
        $foldersOnly->agentSpaceId = 14;
        $foldersOnly->scopeBoundaries = AgentConnectionScopeBoundaries::ofBoundaries(
            AgentConnectionScopeBoundary::of(AgentConnectionScopeBoundary::KIND_DRIVE_ROOTS_ONLY, AgentConnectionScopeBoundary::DRIVE_ROOTS_ONLY_VALUE),
            AgentConnectionScopeBoundary::of(AgentConnectionScopeBoundary::KIND_FOLDER, 'folder-a'),
        );
        $throughFoldersOnly = TestDriveRulesAgentConnectionAccess::throughRelease($foldersOnly);
        $throughFoldersOnly->resolvedItemIdsByRule = $resolvedItemIdsByRule;
        self::assertSame(['folder-a'], $throughFoldersOnly->getAllowedBoundaryValues($agentConnection, AgentConnectionScopeBoundary::KIND_FOLDER), 'a folder released to the team never opens My Drive');
    }

    public function testARuleNeverLimitsAnotherBoundaryKind(): void
    {
        $agentConnection = $this->buildConnection(AgentConnectionScopeBoundary::of(AgentConnectionScopeBoundary::KIND_FOLDER_RULE, self::ALL_SHARED_DRIVES));
        $agentConnectionAccess = $this->buildOwnerAccess([self::ALL_SHARED_DRIVES => ['drive-1']]);
        self::assertNull($agentConnectionAccess->getAllowedBoundaryValues($agentConnection, AgentConnectionScopeBoundary::KIND_FOLDER_AGENT_SPACE));
        self::assertSame([], $agentConnectionAccess->resolvedRuleRequests, 'no rule is resolved for another kind');
    }

    /**
     * @param array<string, string[]> $resolvedItemIdsByRule
     */
    protected function buildOwnerAccess(array $resolvedItemIdsByRule): TestDriveRulesAgentConnectionAccess
    {
        $agentConnectionAccess = TestDriveRulesAgentConnectionAccess::asOwner();
        $agentConnectionAccess->resolvedItemIdsByRule = $resolvedItemIdsByRule;
        return $agentConnectionAccess;
    }

    protected function buildConnection(AgentConnectionScopeBoundary ...$scopeBoundaries): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = 41;
        $agentConnection->provider = AgentConnection::PROVIDER_FAKE;
        $agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $agentConnection->scopeBoundaries = AgentConnectionScopeBoundaries::ofBoundaries(...$scopeBoundaries);
        return $agentConnection;
    }
}

/** Resolves rules from a fixed map instead of asking the provider */
class TestDriveRulesAgentConnectionAccess extends AgentConnectionAccess
{
    /** @var array<string, string[]> */
    public array $resolvedItemIdsByRule = [];

    /** @var string[][] */
    public array $resolvedRuleRequests = [];

    protected function withExpandedDriveRules(AgentConnection $agentConnection, array $itemIds, array $ruleValues): array
    {
        if ($ruleValues === []) {
            return $itemIds;
        }
        $this->resolvedRuleRequests[] = $ruleValues;
        $resolvedItemIds = [];
        foreach ($ruleValues as $ruleValue) {
            $resolvedItemIds = [...$resolvedItemIds, ...($this->resolvedItemIdsByRule[$ruleValue] ?? [])];
        }
        return array_values(array_unique([...$itemIds, ...$resolvedItemIds]));
    }
}
