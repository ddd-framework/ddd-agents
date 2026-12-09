<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionRelease;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionReleaseModel;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineEntityRegistry;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * A team share of drive roots follows its connection, on MariaDB and PostgreSQL: written at the connection's FILES
 * level it is stored "as the connection" in the release's JSON ceilings (no column of its own, no DDL), below it as a
 * fixed cap. A share stored the old way (a fixed snapshot, JSON as older versions wrote it) is read as before and
 * changed only by `app:agent:connections:team-shares-follow-connection`: a dry run lists it and writes nothing,
 * `--apply` lets it follow, a second run finds nothing.
 */
class AgentConnectionTeamSharesFollowConnectionDatabaseTest extends DatabaseTestCase
{
    protected const int ACCOUNT_ID = 11;
    protected const int SPACE_A = 21;
    protected const int SPACE_B = 22;

    protected function setUp(): void
    {
        parent::setUp();
        DoctrineEntityRegistry::clear();
        DDDService::instance()->deactivateEntityRightsRestrictions();
    }

    protected function onTearDown(): void
    {
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
    }

    public function testAShareAtTheConnectionsLevelIsStoredAsTheConnectionAndOneBelowAsAFixedCap(): void
    {
        $agentConnection = $this->storeConnection('Team drive', AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL);
        $agentConnectionsService = $this->getAgentConnectionsService();

        $followingShare = $agentConnectionsService->writeDriveRootsOnlyRelease($agentConnection, self::SPACE_A, ['folder-a'], AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, self::ACCOUNT_ID);
        $fixedShare = $agentConnectionsService->writeDriveRootsOnlyRelease($agentConnection, self::SPACE_B, ['folder-b'], AgentConnectionPermission::LEVEL_READ, self::ACCOUNT_ID);
        self::assertNotNull($followingShare?->id);
        self::assertNotNull($fixedShare?->id);

        DoctrineEntityRegistry::clear();
        self::assertNull($this->readRelease((int)$followingShare->id)->findExplicitCeilingOfCapability(AgentConnectionPermission::CAPABILITY_FILES), 'stored as the connection');
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->readRelease((int)$fixedShare->id)->findExplicitCeilingOfCapability(AgentConnectionPermission::CAPABILITY_FILES), 'stored as a fixed cap');
        self::assertStringContainsString(AgentConnectionRelease::CEILING_AS_CONNECTION, $this->storedCeilingsText((int)$followingShare->id));

        self::assertCount(0, $agentConnectionsService->findTeamSharesAtTheirConnectionsLevel((int)$agentConnection->id)->getElements(), 'a share written now needs no conversion');
    }

    public function testTheCommandListsAnOldShareAtItsConnectionsLevelLetsItFollowOnApplyAndFindsNothingTheSecondTime(): void
    {
        $connectionAtRead = $this->storeConnection('Read drive', AgentConnectionPermission::LEVEL_READ);
        $connectionAtWrite = $this->storeConnection('Write drive', AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL);
        $oldShareId = $this->insertOldTeamShare(901, (int)$connectionAtRead->id, self::SPACE_A, AgentConnectionPermission::LEVEL_READ);
        $belowShareId = $this->insertOldTeamShare(902, (int)$connectionAtWrite->id, self::SPACE_B, AgentConnectionPermission::LEVEL_READ);
        $oldCeilingsText = $this->storedCeilingsText($oldShareId);

        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->readRelease($oldShareId)->findExplicitCeilingOfCapability(AgentConnectionPermission::CAPABILITY_FILES), 'an old row reads as a fixed cap');

        $dryRunTester = $this->runCommand([]);
        self::assertSame(Command::SUCCESS, $dryRunTester->getStatusCode());
        self::assertStringContainsString('would follow the connection', $dryRunTester->getDisplay());
        self::assertStringContainsString('Dry run: 1 team share(s) listed', $dryRunTester->getDisplay());
        self::assertSame($oldCeilingsText, $this->storedCeilingsText($oldShareId), 'the dry run wrote nothing');

        $applyTester = $this->runCommand(['--apply' => true]);
        self::assertSame(Command::SUCCESS, $applyTester->getStatusCode());
        self::assertStringContainsString('1 team share(s) follow their connection now', $applyTester->getDisplay());
        DoctrineEntityRegistry::clear();
        self::assertNull($this->readRelease($oldShareId)->findExplicitCeilingOfCapability(AgentConnectionPermission::CAPABILITY_FILES), 'it follows the connection now');
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->readRelease($belowShareId)->findExplicitCeilingOfCapability(AgentConnectionPermission::CAPABILITY_FILES), 'a share below its connection is an explicit cap and stays');

        $secondTester = $this->runCommand(['--apply' => true]);
        self::assertSame(Command::SUCCESS, $secondTester->getStatusCode());
        self::assertStringContainsString('No team share is stored', $secondTester->getDisplay(), 'idempotent');

        self::assertSame(Command::INVALID, $this->runCommand(['--connectionId' => 'x'])->getStatusCode());
    }

    protected function storeConnection(string $displayName, string $filesLevel): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->provider = AgentConnection::PROVIDER_FAKE;
        $agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $agentConnection->accountId = self::ACCOUNT_ID;
        $agentConnection->displayName = $displayName;
        $agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        $agentConnection->update();
        $agentConnectionPermission = AgentConnectionPermission::newInstance();
        $agentConnectionPermission->agentConnectionId = (int)$agentConnection->id;
        $agentConnectionPermission->capability = AgentConnectionPermission::CAPABILITY_FILES;
        $agentConnectionPermission->level = $filesLevel;
        $agentConnectionPermission->update();
        return $agentConnection;
    }

    /** A team share row as versions before stored it: FILES at a fixed level, the roots-only marker and one folder line */
    protected function insertOldTeamShare(int $id, int $agentConnectionId, int $agentSpaceId, string $filesLevel): int
    {
        $this->insertRow((string)DBAgentConnectionReleaseModel::getTableName(), [
            'id' => $id,
            'agentConnectionId' => $agentConnectionId,
            'targetType' => AgentConnectionRelease::TARGET_AGENT_SPACE,
            'agentSpaceId' => $agentSpaceId,
            'capabilityCeilings' => json_encode(['elements' => [['capability' => AgentConnectionPermission::CAPABILITY_FILES, 'level' => $filesLevel, 'objectType' => 'AgentConnectionCapabilityCeiling']], 'objectType' => 'AgentConnectionCapabilityCeilings'], JSON_THROW_ON_ERROR),
            'scopeBoundaries' => json_encode(['elements' => [
                ['kind' => 'DRIVE_ROOTS_ONLY', 'value' => 'FILES', 'objectType' => 'AgentConnectionScopeBoundary'],
                ['kind' => 'FOLDER', 'value' => 'folder-' . $id, 'objectType' => 'AgentConnectionScopeBoundary'],
            ], 'objectType' => 'AgentConnectionScopeBoundaries'], JSON_THROW_ON_ERROR),
            'grantedByAccountId' => self::ACCOUNT_ID,
        ]);
        return $id;
    }

    protected function readRelease(int $agentConnectionReleaseId): AgentConnectionRelease
    {
        DoctrineEntityRegistry::clear();
        $agentConnectionRelease = AgentConnectionRelease::getService()->find($agentConnectionReleaseId, false);
        self::assertInstanceOf(AgentConnectionRelease::class, $agentConnectionRelease);
        self::assertTrue($agentConnectionRelease->isDriveRootsOnly());
        return $agentConnectionRelease;
    }

    protected function storedCeilingsText(int $agentConnectionReleaseId): string
    {
        return (string)($this->findStoredRow((string)DBAgentConnectionReleaseModel::getTableName(), $agentConnectionReleaseId)['capabilityCeilings'] ?? '');
    }

    /** @param array<string, string|bool> $commandInput */
    protected function runCommand(array $commandInput): CommandTester
    {
        $application = new Application(static::bootTestKernel());
        $commandTester = new CommandTester($application->find('app:agent:connections:team-shares-follow-connection'));
        $commandTester->execute($commandInput);
        return $commandTester;
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        return $agentConnectionsService;
    }
}
