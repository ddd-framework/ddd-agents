<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\Privacy;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Repo\DB\AgentSpaces\DBAgentSpaceModel;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Services\Conversations\Memories\AgentMemoriesService;
use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineEntityRegistry;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Testing\Agents\Privacy\PrivateConversationConversionMarkerTestCase;
use DDD\Tests\Agents\Support\AgentsTestKernel;
use DDD\Tests\Agents\Support\PackageTestDatabaseSchema;
use DDD\Tests\Agents\Support\PackageTestEnvironment;
use DDD\Tests\Agents\Support\ReversibleAIConversationContentCodecService;
use DDD\Tests\Agents\Support\TestContainerRegistry;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The shipped marker test ({@see PrivateConversationConversionMarkerTestCase}) on the package alone, on MariaDB and
 * PostgreSQL: every content column of the package holds the marker, the conversion to private leaves it nowhere.
 * The package kernel is booted here with the test codec in place (an application's bootstrap does that itself).
 */
class PrivateConversationConversionMarkerDatabaseTest extends PrivateConversationConversionMarkerTestCase
{
    public const int ACCOUNT_ID = 961;

    public const int AGENT_SPACE_ID = 72;

    public const int CONVERSATION_ID = 9201;

    protected ?KernelInterface $markerTestKernel = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (PackageTestEnvironment::getDatabaseTestDriver() === null) {
            self::markTestSkipped('Database test: set ' . PackageTestEnvironment::DATABASE_TEST_DRIVER_VARIABLE . '=pdo_mysql|pdo_pgsql');
        }
        if (PackageTestEnvironment::isRunWithFixtureApplication()) {
            self::markTestSkipped('The package alone: the fixture application requires rows of its own for a space');
        }
        $this->markerTestKernel = new AgentsTestKernel((string)($_SERVER['APP_ENV'] ?? 'test'), false);
        $this->markerTestKernel->boot();
        $container = $this->markerTestKernel->getContainer();
        $testContainer = $container->has('test.service_container') ? $container->get('test.service_container') : $container;
        $testContainer->set(
            DDDService::instance()->getContainerServiceClassNameForClass(AIConversationContentCodecService::class),
            new ReversibleAIConversationContentCodecService()
        );
        PackageTestDatabaseSchema::createOnce();
        DoctrineEntityRegistry::clear();
        EntityManagerFactory::clearAllInstanceCaches();
        PackageTestDatabaseSchema::emptyAllTables();
        Config::overrideSettingForTest(AgentMemoriesService::CONFIG_MEMORY_STORE_ENABLED, true);
        DDDService::instance()->deactivateEntityRightsRestrictions();
    }

    protected function tearDown(): void
    {
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        Config::resetSettingOverridesForTest();
        AIConversationContentCodecService::forgetContentPrivacyChangesOfThisProcess();
        $this->markerTestKernel?->shutdown();
        TestContainerRegistry::restoreToBundle();
        parent::tearDown();
    }

    protected function createOpenRootConversation(): AIConversation
    {
        $connection = EntityManagerFactory::getInstance()->getConnection();
        $sqlDialect = EntityManagerFactory::getDialect();
        $connection->executeStatement(
            'INSERT INTO ' . $sqlDialect->quote(DBAccountModel::getTableName()) . ' (' . $sqlDialect->quote('id') . ', ' . $sqlDialect->quote('email') . ') VALUES (?, ?)',
            [self::ACCOUNT_ID, 'marker-test@example.test']
        );
        $connection->executeStatement(
            'INSERT INTO ' . $sqlDialect->quote(DBAgentSpaceModel::getTableName()) . ' (' . $sqlDialect->quote('id') . ', ' . $sqlDialect->quote('accountId') . ') VALUES (?, ?)',
            [self::AGENT_SPACE_ID, self::ACCOUNT_ID]
        );
        $connection->executeStatement(
            'INSERT INTO ' . $sqlDialect->quote(DBAIConversationModel::getTableName()) . ' (' . $sqlDialect->quote('id') . ', ' . $sqlDialect->quote('accountId') . ', '
            . $sqlDialect->quote('agentSpaceId') . ', ' . $sqlDialect->quote('runState') . ') VALUES (?, ?, ?, ?)',
            [self::CONVERSATION_ID, self::ACCOUNT_ID, self::AGENT_SPACE_ID, AIConversationRunState::IDLE]
        );
        $conversation = AIConversation::getService()->find(self::CONVERSATION_ID, useEntityRegistrCache: false);
        self::assertInstanceOf(AIConversation::class, $conversation);
        return $conversation;
    }
}
