<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoot;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionDriveRootModel;
use DDD\Domain\AI\Services\Connections\AgentConnectionDrivePlaceLevelsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveReleasesService;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveRootSchemaService;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineEntityRegistry;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Exceptions\ConflictException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use DDD\Tests\Agents\Support\PackageTestDatabaseSchema;

/**
 * The FILES level of a place on both engines: stored in the column `filesLevel` of the drive roots and read back with
 * its effective level; and a host that deployed the code before its DDL, without the column: roots are written and
 * read as before (the write leaves the column out), every place is as its connection, and a change of a place's
 * level answers 409 instead of failing.
 */
class AgentConnectionDrivePlaceLevelsDatabaseTest extends DatabaseTestCase
{
    protected const int ACCOUNT_ID = 11;

    protected AgentConnection $agentConnection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->getDriveRootSchemaService()->forgetProbedSchema();
        DoctrineEntityRegistry::clear();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        $this->agentConnection = AgentConnection::newInstance();
        $this->agentConnection->provider = AgentConnection::PROVIDER_FAKE;
        $this->agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $this->agentConnection->accountId = self::ACCOUNT_ID;
        $this->agentConnection->displayName = 'Team drive';
        $this->agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $this->agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        $this->agentConnection->update();
        $agentConnectionPermission = AgentConnectionPermission::newInstance();
        $agentConnectionPermission->agentConnectionId = (int)$this->agentConnection->id;
        $agentConnectionPermission->capability = AgentConnectionPermission::CAPABILITY_FILES;
        $agentConnectionPermission->level = AgentConnectionPermission::LEVEL_DELETE_WITH_APPROVAL;
        $agentConnectionPermission->update();
    }

    protected function onTearDown(): void
    {
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        PackageTestDatabaseSchema::recreateOnNextUse();
        $this->getDriveRootSchemaService()->forgetProbedSchema();
    }

    public function testALevelIsStoredAndReadBackWithItsEffectiveLevel(): void
    {
        $agentConnectionDriveRoot = $this->storeRoot('folder-a');
        $placeLevelsService = $this->getPlaceLevelsService();
        self::assertTrue($placeLevelsService->arePlaceFilesLevelsAvailable());

        $placeLevelsService->setFilesLevelOfPlace($this->agentConnection, $agentConnectionDriveRoot, AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL);
        $storedRow = $this->findStoredRow((string)DBAgentConnectionDriveRootModel::getTableName(), (int)$agentConnectionDriveRoot->id);
        self::assertSame(AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, $storedRow['filesLevel']);
        self::assertSame('folder-a', $storedRow['itemId'], 'the partial write left the other columns as they were');

        DoctrineEntityRegistry::clear();
        $readRoots = $this->getDriveReleasesService()->findRootsOfConnection($this->agentConnection);
        $placeLevelsService->fillEffectiveFilesLevels($this->agentConnection, $readRoots);
        $readRoot = $readRoots->getElements()[0];
        self::assertSame(AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, $readRoot->filesLevel);
        self::assertSame(AgentConnectionPermission::LEVEL_DELETE_WITH_APPROVAL, $readRoot->effectiveFilesLevel);
        self::assertTrue($readRoot->writesNeedConsent);
        self::assertTrue($readRoot->deletesNeedConsent);

        $placeLevelsService->setFilesLevelOfPlace($this->agentConnection, $readRoot, null);
        self::assertNull($this->findStoredRow((string)DBAgentConnectionDriveRootModel::getTableName(), (int)$agentConnectionDriveRoot->id)['filesLevel']);
    }

    public function testBeforeTheDdlRootsAreWrittenAndReadAndEveryPlaceIsAsItsConnection(): void
    {
        $this->dropTheFilesLevelColumn();
        $this->getDriveRootSchemaService()->forgetProbedSchema();
        $placeLevelsService = $this->getPlaceLevelsService();
        self::assertFalse($placeLevelsService->arePlaceFilesLevelsAvailable());

        $agentConnectionDriveRoot = $this->storeRoot('folder-b');
        self::assertNotNull($agentConnectionDriveRoot->id, 'the write left the missing column out');
        self::assertArrayNotHasKey('filesLevel', $this->findStoredRow((string)DBAgentConnectionDriveRootModel::getTableName(), (int)$agentConnectionDriveRoot->id));

        DoctrineEntityRegistry::clear();
        $readRoots = $this->getDriveReleasesService()->findRootsOfConnection($this->agentConnection);
        self::assertSame(1, $readRoots->count());
        $placeLevelsService->fillEffectiveFilesLevels($this->agentConnection, $readRoots);
        $readRoot = $readRoots->getElements()[0];
        self::assertNull($readRoot->filesLevel);
        self::assertSame(AgentConnectionPermission::LEVEL_DELETE_WITH_APPROVAL, $readRoot->effectiveFilesLevel);
        self::assertTrue($readRoot->writesNeedConsent, 'without the column: the connection\'s rule, no error');
        self::assertTrue($readRoot->deletesNeedConsent);
        self::assertInstanceOf(AgentConnectionDriveRoot::class, AgentConnectionDriveRoot::getService()->find((int)$agentConnectionDriveRoot->id, false));

        $this->expectException(ConflictException::class);
        $placeLevelsService->setFilesLevelOfPlace($this->agentConnection, $readRoot, AgentConnectionPermission::LEVEL_READ);
    }

    protected function storeRoot(string $itemId): AgentConnectionDriveRoot
    {
        $agentConnectionDriveRoot = AgentConnectionDriveRoot::newInstance();
        $agentConnectionDriveRoot->agentConnectionId = (int)$this->agentConnection->id;
        $agentConnectionDriveRoot->itemId = $itemId;
        $agentConnectionDriveRoot->itemName = 'Marketing';
        $agentConnectionDriveRoot->rootKind = AgentConnectionDriveRoot::KIND_FOLDER;
        $agentConnectionDriveRoot->status = AgentConnectionDriveRoot::STATUS_ACTIVE;
        $agentConnectionDriveRoot->update();
        return $agentConnectionDriveRoot;
    }

    protected function dropTheFilesLevelColumn(): void
    {
        $connection = EntityManagerFactory::getInstance()->getConnection();
        $connection->executeStatement('ALTER TABLE ' . $connection->quoteIdentifier((string)DBAgentConnectionDriveRootModel::getTableName()) . ' DROP COLUMN ' . $connection->quoteIdentifier('filesLevel'));
    }

    protected function getDriveRootSchemaService(): AgentConnectionDriveRootSchemaService
    {
        /** @var AgentConnectionDriveRootSchemaService $agentConnectionDriveRootSchemaService */
        $agentConnectionDriveRootSchemaService = DDDService::instance()->getService(AgentConnectionDriveRootSchemaService::class);
        return $agentConnectionDriveRootSchemaService;
    }

    protected function getPlaceLevelsService(): AgentConnectionDrivePlaceLevelsService
    {
        /** @var AgentConnectionDrivePlaceLevelsService $agentConnectionDrivePlaceLevelsService */
        $agentConnectionDrivePlaceLevelsService = DDDService::instance()->getService(AgentConnectionDrivePlaceLevelsService::class);
        return $agentConnectionDrivePlaceLevelsService;
    }

    protected function getDriveReleasesService(): AgentConnectionDriveReleasesService
    {
        /** @var AgentConnectionDriveReleasesService $agentConnectionDriveReleasesService */
        $agentConnectionDriveReleasesService = DDDService::instance()->getService(AgentConnectionDriveReleasesService::class);
        return $agentConnectionDriveReleasesService;
    }
}
