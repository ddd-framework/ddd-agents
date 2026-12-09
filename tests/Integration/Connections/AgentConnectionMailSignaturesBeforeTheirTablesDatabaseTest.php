<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionMailSignatureModel;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionMailSignatureVersionModel;
use DDD\Domain\AI\Services\Connections\AgentConnectionMailSignatureSchemaService;
use DDD\Domain\AI\Services\Connections\AgentConnectionMailSignatureService;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineEntityRegistry;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use DDD\Tests\Agents\Support\PackageTestDatabaseSchema;

/**
 * A host that deployed 0.43.0 before the DDL of the signature tables, on both engines: the probe names the missing
 * tables, nothing is read (a draft gets no signature) and every write is refused instead of failing in the database.
 */
class AgentConnectionMailSignaturesBeforeTheirTablesDatabaseTest extends DatabaseTestCase
{
    protected AgentConnection $mailConnection;

    protected function setUp(): void
    {
        parent::setUp();
        $connection = EntityManagerFactory::getInstance()->getConnection();
        $connection->executeStatement('DROP TABLE ' . $connection->quoteIdentifier((string)DBAgentConnectionMailSignatureVersionModel::getTableName()));
        $connection->executeStatement('DROP TABLE ' . $connection->quoteIdentifier((string)DBAgentConnectionMailSignatureModel::getTableName()));
        $this->getSchemaService()->forgetProbedSchema();
        DoctrineEntityRegistry::clear();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        $this->mailConnection = AgentConnection::newInstance();
        $this->mailConnection->provider = AgentConnection::PROVIDER_FAKE;
        $this->mailConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $this->mailConnection->status = AgentConnection::STATUS_CONNECTED;
        $this->mailConnection->accountId = 11;
        $this->mailConnection->displayName = 'Mailbox';
        $this->mailConnection->externalAddress = 'anna@example.org';
        $this->mailConnection = $this->mailConnection->update();
    }

    protected function onTearDown(): void
    {
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        PackageTestDatabaseSchema::recreateOnNextUse();
        $this->getSchemaService()->forgetProbedSchema();
    }

    public function testNothingIsReadAndEveryWriteIsRefused(): void
    {
        self::assertFalse($this->getSchemaService()->hasMailSignatureTables());
        self::assertStringContainsString('AgentConnectionMailSignatures', (string)$this->getSchemaService()->findMissingSchemaReason());

        $signatureService = $this->getSignatureService();
        self::assertSame(0, $signatureService->findSignaturesOfConnection($this->mailConnection)->count());
        self::assertNull($signatureService->findVersion(1));
        self::assertNull($signatureService->syncFromProvider($this->mailConnection, 'anna@example.org'));
        $this->expectException(AgentConnectionRefusedException::class);
        $signatureService->setAutoAppend($this->mailConnection, 'anna@example.org', false);
    }

    public function testWithTheTablesTheProbeIsComplete(): void
    {
        PackageTestDatabaseSchema::recreateOnNextUse();
        PackageTestDatabaseSchema::createOnce();
        $this->getSchemaService()->forgetProbedSchema();

        self::assertTrue($this->getSchemaService()->hasMailSignatureTables());
        self::assertSame(0, $this->getSignatureService()->findSignaturesOfConnection($this->mailConnection)->count());
    }

    protected function getSchemaService(): AgentConnectionMailSignatureSchemaService
    {
        /** @var AgentConnectionMailSignatureSchemaService $agentConnectionMailSignatureSchemaService */
        $agentConnectionMailSignatureSchemaService = DDDService::instance()->getService(AgentConnectionMailSignatureSchemaService::class);
        return $agentConnectionMailSignatureSchemaService;
    }

    protected function getSignatureService(): AgentConnectionMailSignatureService
    {
        /** @var AgentConnectionMailSignatureService $agentConnectionMailSignatureService */
        $agentConnectionMailSignatureService = DDDService::instance()->getService(AgentConnectionMailSignatureService::class);
        return $agentConnectionMailSignatureService;
    }
}
