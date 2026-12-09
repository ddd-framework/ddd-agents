<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessage;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionThreadMessageModel;
use DDD\Domain\AI\Services\Connections\AgentConnectionThreadMessagesService;
use DDD\Domain\AI\Services\Connections\AgentConnectionThreadMessageStepSchemaService;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineEntityRegistry;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use DDD\Tests\Agents\Support\PackageTestDatabaseSchema;

/**
 * The step a chat answer answered (`AgentConnectionThreadMessage::$stepConfirmationId`) on both engines: stored with
 * the answer row and read back; and a host that deployed the code before its DDL, without the column: the answer row
 * is written and read as before (the write leaves the column out, the step reads null).
 */
class AgentConnectionThreadMessageStepDatabaseTest extends DatabaseTestCase
{
    protected const int ACCOUNT_ID = 11;

    protected AgentConnectionThread $agentConnectionThread;

    protected function setUp(): void
    {
        parent::setUp();
        $this->getStepSchemaService()->forgetProbedSchema();
        DoctrineEntityRegistry::clear();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->provider = AgentConnection::PROVIDER_SLACK;
        $agentConnection->ownership = AgentConnection::OWNERSHIP_AGENT_OWNED;
        $agentConnection->accountId = self::ACCOUNT_ID;
        $agentConnection->displayName = 'Team chat';
        $agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        $agentConnection->update();
        $this->agentConnectionThread = AgentConnectionThread::newInstance();
        $this->agentConnectionThread->agentConnectionId = (int)$agentConnection->id;
        $this->agentConnectionThread->externalChannelId = 'C0TEAM';
        $this->agentConnectionThread->externalThreadId = '1700000000.000100';
        $this->agentConnectionThread->aiConversationId = 900;
        $this->agentConnectionThread->openedByAccountId = self::ACCOUNT_ID;
        $this->agentConnectionThread->update();
    }

    protected function onTearDown(): void
    {
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        // the next test gets the full schema again
        PackageTestDatabaseSchema::recreateOnNextUse();
        $this->getStepSchemaService()->forgetProbedSchema();
    }

    public function testAnAnswerRowStoresTheStepItAnsweredAndReadsItBack(): void
    {
        self::assertTrue($this->getStepSchemaService()->canAnswerRowsNameTheirStep());

        $answerRow = $this->persistAnswerRow(41);

        self::assertSame(41, (int)$this->findStoredRow((string)DBAgentConnectionThreadMessageModel::getTableName(), (int)$answerRow->id)['stepConfirmationId']);
        self::assertSame(41, $this->readAnswerRow((int)$answerRow->id)?->stepConfirmationId);
    }

    public function testBeforeTheDdlTheAnswerRowIsWrittenAndReadWithoutItsStep(): void
    {
        $this->dropTheStepConfirmationIdColumn();
        $this->getStepSchemaService()->forgetProbedSchema();
        self::assertFalse($this->getStepSchemaService()->canAnswerRowsNameTheirStep());

        $answerRow = $this->persistAnswerRow(41);

        self::assertNotNull($answerRow->id, 'the write left the missing column out');
        self::assertArrayNotHasKey('stepConfirmationId', $this->findStoredRow((string)DBAgentConnectionThreadMessageModel::getTableName(), (int)$answerRow->id));
        $readRow = $this->readAnswerRow((int)$answerRow->id);
        self::assertInstanceOf(AgentConnectionThreadMessage::class, $readRow);
        self::assertNull($readRow->stepConfirmationId, 'the view falls back to the step\'s stored answer');
        self::assertSame(AgentConnectionThreadMessage::MARKER_STEP_APPROVED, $readRow->marker);
    }

    protected function persistAnswerRow(int $stepConfirmationId): AgentConnectionThreadMessage
    {
        $answerMessage = AgentConnectionThreadMessage::newInstance();
        $answerMessage->agentConnectionId = (int)$this->agentConnectionThread->agentConnectionId;
        $answerMessage->agentConnectionThreadId = (int)$this->agentConnectionThread->id;
        $answerMessage->externalMessageId = '1700000000.000200';
        $answerMessage->authorAccountId = self::ACCOUNT_ID;
        $answerMessage->marker = AgentConnectionThreadMessage::MARKER_STEP_APPROVED;
        $answerMessage->decidedBy = AgentConnectionThreadMessage::DECIDED_BY_BUTTON;
        $answerMessage->stepConfirmationId = $stepConfirmationId;
        $answerMessage->postedAt = new DateTime();
        return $this->getThreadMessagesService()->persistMessage($answerMessage);
    }

    protected function readAnswerRow(int $answerRowId): ?AgentConnectionThreadMessage
    {
        DoctrineEntityRegistry::clear();
        foreach ($this->getThreadMessagesService()->findMessagesOfThreads([(int)$this->agentConnectionThread->id])->getElements() as $agentConnectionThreadMessage) {
            if ((int)$agentConnectionThreadMessage->id === $answerRowId) {
                return $agentConnectionThreadMessage;
            }
        }
        return null;
    }

    protected function dropTheStepConfirmationIdColumn(): void
    {
        $connection = EntityManagerFactory::getInstance()->getConnection();
        $connection->executeStatement('ALTER TABLE ' . $connection->quoteIdentifier((string)DBAgentConnectionThreadMessageModel::getTableName()) . ' DROP COLUMN ' . $connection->quoteIdentifier('stepConfirmationId'));
    }

    protected function getStepSchemaService(): AgentConnectionThreadMessageStepSchemaService
    {
        /** @var AgentConnectionThreadMessageStepSchemaService $agentConnectionThreadMessageStepSchemaService */
        $agentConnectionThreadMessageStepSchemaService = DDDService::instance()->getService(AgentConnectionThreadMessageStepSchemaService::class);
        return $agentConnectionThreadMessageStepSchemaService;
    }

    protected function getThreadMessagesService(): AgentConnectionThreadMessagesService
    {
        /** @var AgentConnectionThreadMessagesService $agentConnectionThreadMessagesService */
        $agentConnectionThreadMessagesService = DDDService::instance()->getService(AgentConnectionThreadMessagesService::class);
        return $agentConnectionThreadMessagesService;
    }
}
