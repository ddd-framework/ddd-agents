<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCapabilityCeilings;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionRelease;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionReleaseModel;
use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineEntityRegistry;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\Connections\AccountSpacesDatabaseAgentConnectionsService;
use DDD\Tests\Agents\Support\DatabaseTestCase;

/**
 * A release of a connection to every space of an account on MariaDB and PostgreSQL: one row with the kind
 * ACCOUNT_SPACES and no space (no column of its own, no DDL), read back and resolved through the host's answers; the
 * connection lists of a member of a covered space hold it, also of a space created later; a release to one space
 * defines its space; revoking the release to every space leaves it; the main mark of a covered space is kept per space
 * in the JSON ceilings. A release row as earlier versions stored it reads as before.
 */
class AgentConnectionAccountSpacesReleaseDatabaseTest extends DatabaseTestCase
{
    protected const int OWNER_ACCOUNT_ID = 31;
    protected const int MEMBER_ACCOUNT_ID = 32;
    protected const int SPACE_A = 41;
    protected const int SPACE_B = 42;
    protected const int SPACE_CREATED_LATER = 43;

    protected AccountSpacesDatabaseAgentConnectionsService $agentConnectionsService;

    protected function setUp(): void
    {
        parent::setUp();
        DoctrineEntityRegistry::clear();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        $this->agentConnectionsService = new AccountSpacesDatabaseAgentConnectionsService();
        $this->agentConnectionsService->shareableAgentSpaceIds = [self::SPACE_A, self::SPACE_B];
        $this->agentConnectionsService->memberAgentSpaceIdsByAccountId[self::MEMBER_ACCOUNT_ID] = [self::SPACE_A, self::SPACE_B, self::SPACE_CREATED_LATER];
    }

    protected function onTearDown(): void
    {
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
    }

    public function testTheReleaseIsOneRowWithoutASpaceAndReachesTheMembersOfEveryCoveredSpaceAlsoOfALaterOne(): void
    {
        $agentConnection = $this->storeConnection('Team drive');
        $accountSpacesRelease = $this->agentConnectionsService->releaseToAccountSpaces($agentConnection, $this->filesCeilings(AgentConnectionPermission::LEVEL_READ), self::OWNER_ACCOUNT_ID);

        $storedRow = $this->findStoredRow((string)DBAgentConnectionReleaseModel::getTableName(), (int)$accountSpacesRelease->id);
        self::assertSame(AgentConnectionRelease::TARGET_ACCOUNT_SPACES, $storedRow['targetType']);
        self::assertNull($storedRow['agentSpaceId']);
        self::assertSame(self::OWNER_ACCOUNT_ID, (int)$storedRow['grantedByAccountId']);

        DoctrineEntityRegistry::clear();
        self::assertSame([(int)$accountSpacesRelease->id], $this->idsOf($this->agentConnectionsService->findActiveAccountSpacesReleases()->getElements()));
        self::assertSame([(int)$agentConnection->id], $this->usableConnectionIds(self::MEMBER_ACCOUNT_ID, AgentConnectionReach::inSpace(self::SPACE_B)));
        self::assertSame([(int)$agentConnection->id], $this->usableConnectionIds(self::MEMBER_ACCOUNT_ID, AgentConnectionReach::acrossMemberSpaces()));
        self::assertSame([], $this->usableConnectionIds(self::MEMBER_ACCOUNT_ID, AgentConnectionReach::inSpace(self::SPACE_CREATED_LATER)), 'not covered yet');
        self::assertSame([], $this->usableConnectionIds(99, AgentConnectionReach::inSpace(self::SPACE_A)), 'no member: nothing');

        $this->agentConnectionsService->shareableAgentSpaceIds[] = self::SPACE_CREATED_LATER;
        DoctrineEntityRegistry::clear();
        self::assertSame([(int)$agentConnection->id], $this->usableConnectionIds(self::MEMBER_ACCOUNT_ID, AgentConnectionReach::inSpace(self::SPACE_CREATED_LATER)), 'a space created later is covered');
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->filesCeilingIn($agentConnection, self::SPACE_CREATED_LATER));
    }

    public function testAnAccountWithoutASpaceReleasesAndOneSpaceLoadsOnlyTheReleasesOfTheAccountsTheHostNames(): void
    {
        $this->agentConnectionsService->shareableAgentSpaceIds = [];
        $agentConnection = $this->storeConnection('Team drive');
        $accountSpacesRelease = $this->agentConnectionsService->releaseToAccountSpaces($agentConnection, $this->filesCeilings(AgentConnectionPermission::LEVEL_READ), self::OWNER_ACCOUNT_ID);
        self::assertNotNull($accountSpacesRelease->id, 'stored although the account has no space yet');
        DoctrineEntityRegistry::clear();
        self::assertSame([], $this->usableConnectionIds(self::MEMBER_ACCOUNT_ID, AgentConnectionReach::inSpace(self::SPACE_A)));

        $this->agentConnectionsService->shareableAgentSpaceIds = [self::SPACE_A];
        DoctrineEntityRegistry::clear();
        self::assertSame([(int)$agentConnection->id], $this->usableConnectionIds(self::MEMBER_ACCOUNT_ID, AgentConnectionReach::inSpace(self::SPACE_A)), 'the space created on first use');

        self::assertSame([(int)$accountSpacesRelease->id], $this->idsOf($this->agentConnectionsService->findActiveAccountSpacesReleases([self::OWNER_ACCOUNT_ID])->getElements()));
        self::assertSame([], $this->agentConnectionsService->findActiveAccountSpacesReleases([99])->getElements());
        self::assertSame([], $this->agentConnectionsService->findActiveAccountSpacesReleases([])->getElements());
        $this->agentConnectionsService->accountIdsWhoseSpacesMayIncludeAgentSpace = [99];
        DoctrineEntityRegistry::clear();
        self::assertSame([], $this->usableConnectionIds(self::MEMBER_ACCOUNT_ID, AgentConnectionReach::inSpace(self::SPACE_A)), 'an account the host does not name covers nothing in the space');
        self::assertSame([], $this->agentConnectionsService->findEffectiveReleasesToAgentSpace(self::SPACE_A)->getElements());
    }

    public function testAReleaseToOneSpaceDefinesItsSpaceAndStaysWhenTheReleaseToEverySpaceIsRevoked(): void
    {
        $agentConnection = $this->storeConnection('Team drive');
        $this->agentConnectionsService->releaseToAccountSpaces($agentConnection, $this->filesCeilings(AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL), self::OWNER_ACCOUNT_ID);
        $singleRelease = $this->agentConnectionsService->releaseToAgentSpace($agentConnection, self::SPACE_A, $this->filesCeilings(AgentConnectionPermission::LEVEL_READ), self::OWNER_ACCOUNT_ID);

        DoctrineEntityRegistry::clear();
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->filesCeilingIn($agentConnection, self::SPACE_A), 'lower in its space');
        self::assertSame(AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, $this->filesCeilingIn($agentConnection, self::SPACE_B));

        self::assertSame(1, $this->agentConnectionsService->revokeAccountSpacesRelease($agentConnection, self::OWNER_ACCOUNT_ID));
        DoctrineEntityRegistry::clear();
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->filesCeilingIn($agentConnection, self::SPACE_A), 'the release to one space stays');
        self::assertNull($this->filesCeilingIn($agentConnection, self::SPACE_B));
        self::assertNull($this->findStoredRow((string)DBAgentConnectionReleaseModel::getTableName(), (int)$singleRelease->id)['revokedAt']);
        self::assertSame([], $this->agentConnectionsService->findActiveAccountSpacesReleases()->getElements());
    }

    public function testTheMainMarkOfACoveredSpaceIsKeptPerSpaceInTheJsonCeilings(): void
    {
        $agentConnection = $this->storeConnection('Team drive');
        $accountSpacesRelease = $this->agentConnectionsService->releaseToAccountSpaces($agentConnection, $this->filesCeilings(AgentConnectionPermission::LEVEL_READ), self::OWNER_ACCOUNT_ID);
        $this->agentConnectionsService->setMainConnectionOfAgentSpace($agentConnection, self::SPACE_B, AgentConnectionPermission::CAPABILITY_FILES, true, self::OWNER_ACCOUNT_ID);

        self::assertStringContainsString('mainInAgentSpaceIds', $this->storedCeilingsText((int)$accountSpacesRelease->id));
        DoctrineEntityRegistry::clear();
        self::assertSame($agentConnection->id, $this->agentConnectionsService->findMainConnectionOfAgentSpace(self::SPACE_B, AgentConnectionPermission::CAPABILITY_FILES, $agentConnection)?->id);
        self::assertNull($this->agentConnectionsService->findMainConnectionOfAgentSpace(self::SPACE_A, AgentConnectionPermission::CAPABILITY_FILES, $agentConnection));
    }

    public function testTheManagementViewOfAHostThatNamesTheAccountsSpacesAnswersAsTheListingPath(): void
    {
        $agentConnection = $this->storeConnection('Team drive');
        $this->agentConnectionsService->releaseToAccountSpaces($agentConnection, $this->filesCeilings(AgentConnectionPermission::LEVEL_READ), self::OWNER_ACCOUNT_ID);
        $definedConnection = $this->storeConnection('Archive drive');
        $this->agentConnectionsService->releaseToAccountSpaces($definedConnection, $this->filesCeilings(AgentConnectionPermission::LEVEL_READ), self::OWNER_ACCOUNT_ID);
        $this->agentConnectionsService->releaseToAgentSpace($definedConnection, self::SPACE_A, $this->filesCeilings(AgentConnectionPermission::LEVEL_READ), self::OWNER_ACCOUNT_ID);
        $managementReach = AgentConnectionReach::acrossMemberSpaces();
        $memberSpaceCases = [[self::SPACE_A], [self::SPACE_B], [self::SPACE_CREATED_LATER], []];

        $listedAnswers = [];
        foreach ($memberSpaceCases as $memberAgentSpaceIds) {
            $this->agentConnectionsService->memberAgentSpaceIdsByAccountId[self::MEMBER_ACCOUNT_ID] = $memberAgentSpaceIds;
            DoctrineEntityRegistry::clear();
            $listedAnswers[] = $this->usableConnectionIds(self::MEMBER_ACCOUNT_ID, $managementReach);
        }
        self::assertSame([[(int)$agentConnection->id], [(int)$agentConnection->id, (int)$definedConnection->id], [], []], $listedAnswers);

        $this->agentConnectionsService->allMemberAgentSpaceIdsOfAccount = [self::SPACE_A, self::SPACE_B, self::SPACE_CREATED_LATER];
        $this->agentConnectionsService->accountIdsWhoseSpacesMayIncludeAgentSpace = [self::OWNER_ACCOUNT_ID];
        $narrowedAnswers = [];
        foreach ($memberSpaceCases as $memberAgentSpaceIds) {
            $this->agentConnectionsService->memberAgentSpaceIdsByAccountId[self::MEMBER_ACCOUNT_ID] = $memberAgentSpaceIds;
            DoctrineEntityRegistry::clear();
            $narrowedAnswers[] = $this->usableConnectionIds(self::MEMBER_ACCOUNT_ID, $managementReach);
        }
        self::assertSame($listedAnswers, $narrowedAnswers, 'the same answer from the reader\'s spaces');
        $this->agentConnectionsService->accountIdsWhoseSpacesMayIncludeAgentSpace = [99];
        $this->agentConnectionsService->memberAgentSpaceIdsByAccountId[self::MEMBER_ACCOUNT_ID] = [self::SPACE_B];
        DoctrineEntityRegistry::clear();
        self::assertSame([], $this->usableConnectionIds(self::MEMBER_ACCOUNT_ID, $managementReach), 'only the releases of the named accounts are loaded');
    }

    public function testTheReleaseToEverySpaceIsLoadedByItsIdOnlyWhileActive(): void
    {
        $agentConnection = $this->storeConnection('Team drive');
        $accountSpacesRelease = $this->agentConnectionsService->releaseToAccountSpaces($agentConnection, $this->filesCeilings(AgentConnectionPermission::LEVEL_READ), self::OWNER_ACCOUNT_ID);
        $singleRelease = $this->agentConnectionsService->releaseToAgentSpace($agentConnection, self::SPACE_A, $this->filesCeilings(AgentConnectionPermission::LEVEL_READ), self::OWNER_ACCOUNT_ID);

        DoctrineEntityRegistry::clear();
        self::assertSame((int)$accountSpacesRelease->id, (int)$this->agentConnectionsService->findActiveAccountSpacesReleaseByIdForTest((int)$accountSpacesRelease->id)?->id);
        self::assertNull($this->agentConnectionsService->findActiveAccountSpacesReleaseByIdForTest((int)$singleRelease->id), 'a release to one space is no such release');
        self::assertSame(1, $this->agentConnectionsService->revokeAccountSpacesRelease($agentConnection, self::OWNER_ACCOUNT_ID));
        DoctrineEntityRegistry::clear();
        self::assertNull($this->agentConnectionsService->findActiveAccountSpacesReleaseByIdForTest((int)$accountSpacesRelease->id), 'a revoked one is not loaded');
    }

    public function testAReleaseRowAsEarlierVersionsStoredItReadsAsBefore(): void
    {
        $agentConnection = $this->storeConnection('Team drive');
        $this->insertRow((string)DBAgentConnectionReleaseModel::getTableName(), [
            'id' => 951,
            'agentConnectionId' => (int)$agentConnection->id,
            'targetType' => AgentConnectionRelease::TARGET_AGENT_SPACE,
            'agentSpaceId' => self::SPACE_A,
            'capabilityCeilings' => json_encode(['elements' => [['capability' => AgentConnectionPermission::CAPABILITY_FILES, 'level' => AgentConnectionPermission::LEVEL_READ, 'isMainInAgentSpace' => true, 'objectType' => 'AgentConnectionCapabilityCeiling']], 'objectType' => 'AgentConnectionCapabilityCeilings'], JSON_THROW_ON_ERROR),
            'grantedByAccountId' => self::OWNER_ACCOUNT_ID,
        ]);

        DoctrineEntityRegistry::clear();
        self::assertSame([], $this->agentConnectionsService->findActiveAccountSpacesReleases()->getElements());
        $effectiveReleases = $this->agentConnectionsService->findEffectiveReleasesOfConnection($agentConnection)->getElements();
        self::assertSame([951], $this->idsOf($effectiveReleases));
        $oldRelease = array_values($effectiveReleases)[0];
        self::assertFalse($oldRelease->isToAccountSpaces());
        self::assertTrue($oldRelease->isMainForCapability(AgentConnectionPermission::CAPABILITY_FILES));
        self::assertSame([], $oldRelease->capabilityCeilings->getElements()[array_key_first($oldRelease->capabilityCeilings->getElements())]->mainInAgentSpaceIds, 'a ceiling without the field reads empty');
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->filesCeilingIn($agentConnection, self::SPACE_A));
        self::assertNull($this->filesCeilingIn($agentConnection, self::SPACE_B));
        self::assertSame([], $this->usableConnectionIds(self::MEMBER_ACCOUNT_ID, AgentConnectionReach::acrossMemberSpaces()), 'no release to every space: nothing added to the lists');
    }

    protected function storeConnection(string $displayName): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->provider = AgentConnection::PROVIDER_FAKE;
        $agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $agentConnection->accountId = self::OWNER_ACCOUNT_ID;
        $agentConnection->displayName = $displayName;
        $agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        $agentConnection->update();
        $agentConnectionPermission = AgentConnectionPermission::newInstance();
        $agentConnectionPermission->agentConnectionId = (int)$agentConnection->id;
        $agentConnectionPermission->capability = AgentConnectionPermission::CAPABILITY_FILES;
        $agentConnectionPermission->level = AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL;
        $agentConnectionPermission->update();
        return $agentConnection;
    }

    protected function filesCeilings(string $filesLevel): AgentConnectionCapabilityCeilings
    {
        return AgentConnectionCapabilityCeilings::fromLevelsByCapability([AgentConnectionPermission::CAPABILITY_FILES => $filesLevel]);
    }

    protected function filesCeilingIn(AgentConnection $agentConnection, int $agentSpaceId): ?string
    {
        return $this->agentConnectionsService->getAccessOfAccount($agentConnection, self::MEMBER_ACCOUNT_ID, AgentConnectionReach::inSpace($agentSpaceId), AgentConnectionPermission::CAPABILITY_FILES)
            ?->getCeiling(AgentConnectionPermission::CAPABILITY_FILES);
    }

    /** @return int[] the connections the account's lists hold through a release to every space of an account */
    protected function usableConnectionIds(int $accountId, AgentConnectionReach $agentConnectionReach): array
    {
        return $this->agentConnectionsService->findConnectionIdsReachedThroughAccountSpacesReleasesForTest($accountId, $agentConnectionReach);
    }

    /**
     * @param array<int|string, AgentConnection|AgentConnectionRelease> $entities
     * @return int[]
     */
    protected function idsOf(array $entities): array
    {
        $entityIds = [];
        foreach ($entities as $entity) {
            $entityIds[] = (int)$entity->id;
        }
        return $entityIds;
    }

    protected function storedCeilingsText(int $agentConnectionReleaseId): string
    {
        return (string)($this->findStoredRow((string)DBAgentConnectionReleaseModel::getTableName(), $agentConnectionReleaseId)['capabilityCeilings'] ?? '');
    }
}
