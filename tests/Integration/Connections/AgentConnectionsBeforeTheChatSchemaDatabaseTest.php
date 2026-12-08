<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAddress;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAddresses;
use DDD\Domain\AI\Entities\Connections\AgentConnectionApprovalRequest;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionAddressModel;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionThreadMessageModel;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionThreadModel;
use DDD\Domain\AI\Services\Connections\AgentConnectionApprovalRequestsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionChatSchemaService;
use DDD\Domain\AI\Services\Connections\AgentConnectionConnectsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionInboundService;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineEntityRegistry;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionChatChannelConversationsGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionChatConversationGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionChatConversationsGetRequestDto;
use DDD\Tests\Agents\Support\Connections\ChatConversationsEndpointsBeforeTheSchema;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use DDD\Tests\Agents\Support\PackageTestDatabaseSchema;
use ReflectionMethod;

/**
 * A host that deployed 0.33 before its DDL, on both engines: the tables of addresses and threads lack the new columns
 * and the table of the chat messages is missing. Every reader of a connection works as in 0.32 — an approval request
 * of a mail connection (posted to the approval channels), the addresses the connections list, the detail and the chat
 * tools read, the internal channels of the operations, the own-thread check of a chat post — writes leave the missing
 * columns out, and the chat conversations routes answer empty with a note instead of failing.
 */
class AgentConnectionsBeforeTheChatSchemaDatabaseTest extends DatabaseTestCase
{
    protected const int ACCOUNT_ID = 11;
    protected const string CHANNEL_ID = 'C0APPROVALS';

    protected AgentConnection $slackConnection;

    protected AgentConnection $mailConnection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dropTheChatSchema();
        $this->getChatSchemaService()->forgetProbedSchema();
        DoctrineEntityRegistry::clear();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        $this->slackConnection = $this->storeConnection(AgentConnection::PROVIDER_SLACK, AgentConnection::OWNERSHIP_AGENT_OWNED, 'Team chat');
        $this->mailConnection = $this->storeConnection(AgentConnection::PROVIDER_FAKE, AgentConnection::OWNERSHIP_ACCOUNT_GRANTED, 'Mailbox');
    }

    protected function onTearDown(): void
    {
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        // the next test gets the full schema again
        PackageTestDatabaseSchema::recreateOnNextUse();
        $this->getChatSchemaService()->forgetProbedSchema();
    }

    public function testTheSchemaServiceNamesWhatIsMissing(): void
    {
        $chatSchemaService = $this->getChatSchemaService();
        self::assertFalse($chatSchemaService->isChatSchemaComplete());
        self::assertSame(AgentConnectionChatSchemaService::ADDRESS_COLUMNS, $chatSchemaService->findMissingColumnsOfModel(DBAgentConnectionAddressModel::class));
        self::assertSame(AgentConnectionChatSchemaService::THREAD_COLUMNS, $chatSchemaService->findMissingColumnsOfModel(DBAgentConnectionThreadModel::class));
        self::assertNotSame([], $chatSchemaService->findMissingColumnsOfModel(DBAgentConnectionThreadMessageModel::class));
    }

    public function testAChannelIsReleasedAndReadAsIn032(): void
    {
        $agentConnectionAddress = $this->releaseApprovalChannel();
        self::assertNotNull($agentConnectionAddress->id, 'the write left the missing columns out');
        $storedRow = $this->findStoredRow((string)DBAgentConnectionAddressModel::getTableName(), (int)$agentConnectionAddress->id);
        self::assertSame(self::CHANNEL_ID, $storedRow['externalAddress']);
        self::assertArrayNotHasKey('agentSpaceId', $storedRow);

        DoctrineEntityRegistry::clear();
        $agentConnectionsService = $this->getAgentConnectionsService();
        $addresses = $agentConnectionsService->findAddressesOfConnection($this->slackConnection);
        self::assertSame(1, $addresses->count(), 'the list, the detail and the chat tools read the addresses');
        $readAddress = $addresses->getElements()[0];
        self::assertSame(AgentConnectionAddress::USE_APPROVALS, $readAddress->getEffectivePostingUse());
        self::assertSame(AgentConnectionAddress::BEHAVIOUR_WATCH, $readAddress->getEffectiveBehaviour());
        self::assertNull($readAddress->agentSpaceId, 'no space before its column');
        self::assertSame(AgentConnectionAddress::DEFAULT_WATCH_COOLDOWN_MINUTES, $readAddress->getWatchCooldownMinutes());
        self::assertSame([self::CHANNEL_ID], $agentConnectionsService->findConfiguredAddressesOfConnection($this->slackConnection));
        $singleAddress = AgentConnectionAddress::getService()->find((int)$agentConnectionAddress->id, false);
        self::assertInstanceOf(AgentConnectionAddress::class, $singleAddress);

        $findInternalChannelIds = new ReflectionMethod(AgentConnectionOperationsService::class, 'findInternalChannelIds');
        self::assertSame([self::CHANNEL_ID], $findInternalChannelIds->invoke(DDDService::instance()->getService(AgentConnectionOperationsService::class), $this->slackConnection));

        // a changed audience would end the channel's running rows: there is no end before its column
        $this->getConnectsService()->upsertAddress($this->slackConnection, self::CHANNEL_ID, 'approvals', AgentConnectionAddress::BEHAVIOUR_WATCH, AgentConnectionAddress::USE_APPROVALS, AgentConnectionAddress::AUDIENCE_EXTERNAL, null, null);
        self::assertSame(0, DDDService::instance()->getService(AgentConnectionInboundService::class)->endRunningThreadsOfChannel($this->slackConnection, self::CHANNEL_ID));
    }

    public function testAnApprovalRequestOfAMailConnectionIsOpenedAndPostedToTheApprovalChannels(): void
    {
        $this->releaseApprovalChannel();
        DoctrineEntityRegistry::clear();
        $findApprovalChannels = new ReflectionMethod(AgentConnectionApprovalRequestsService::class, 'findApprovalChannels');
        /** @var AgentConnectionApprovalRequestsService $agentConnectionApprovalRequestsService */
        $agentConnectionApprovalRequestsService = DDDService::instance()->getService(AgentConnectionApprovalRequestsService::class);
        /** @var AgentConnectionAddresses $approvalChannels */
        $approvalChannels = $findApprovalChannels->invoke($agentConnectionApprovalRequestsService);
        self::assertSame(1, $approvalChannels->count());

        $mailStep = AgentConnectionOperation::create($this->mailConnection, AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionAction::OPERATION_SEND, 'sendMail', self::ACCOUNT_ID, null);
        $agentConnectionApprovalRequest = $agentConnectionApprovalRequestsService->openRequest($mailStep);
        self::assertSame(AgentConnectionApprovalRequest::STATUS_OPEN, $agentConnectionApprovalRequest->status);
        self::assertNotNull($agentConnectionApprovalRequest->id, 'stored and offered to the approval channels without an error');
    }

    public function testAThreadRowOf032IsWrittenAndReadAndIsTheOwnThreadOfItsConversation(): void
    {
        $agentConnectionThread = AgentConnectionThread::newInstance();
        $agentConnectionThread->agentConnectionId = (int)$this->slackConnection->id;
        $agentConnectionThread->externalChannelId = self::CHANNEL_ID;
        $agentConnectionThread->externalThreadId = '1700000000.000100';
        $agentConnectionThread->aiConversationId = 900;
        $agentConnectionThread->openedByAccountId = self::ACCOUNT_ID;
        $agentConnectionThread->update();
        self::assertNotNull($agentConnectionThread->id);

        DoctrineEntityRegistry::clear();
        $readThread = AgentConnectionThread::getService()->find((int)$agentConnectionThread->id, false);
        self::assertInstanceOf(AgentConnectionThread::class, $readThread);
        self::assertFalse($readThread->isEnded());
        self::assertSame(AgentConnectionThread::SCOPE_THREAD, $readThread->getEffectiveScope());
        self::assertTrue($this->getAgentConnectionsService()->isOwnChatThreadOfConversation($this->slackConnection, 900, self::ACCOUNT_ID, self::CHANNEL_ID, '1700000000.000100'), 'a chat post checks its own thread');
    }

    public function testTheChatConversationsRoutesAnswerEmptyWithANote(): void
    {
        $account = Account::newInstance();
        $account->id = self::ACCOUNT_ID;
        $endpoints = new ChatConversationsEndpointsBeforeTheSchema($account, $this->slackConnection);

        $listRequest = new AdminAgentConnectionChatConversationsGetRequestDto();
        $listRequest->connectionId = (int)$this->slackConnection->id;
        $list = $endpoints->listAgentConnectionChatConversations($listRequest);
        self::assertSame(0, $list->conversations->count());
        self::assertStringContainsString('database changes', (string)$list->schemaMissingNote);

        $channelRequest = new AdminAgentConnectionChatChannelConversationsGetRequestDto();
        $channelRequest->connectionId = (int)$this->slackConnection->id;
        $channelRequest->channelId = self::CHANNEL_ID;
        self::assertNotNull($endpoints->listAgentConnectionChatChannelConversations($channelRequest)->schemaMissingNote);

        $detailRequest = new AdminAgentConnectionChatConversationGetRequestDto();
        $detailRequest->connectionId = (int)$this->slackConnection->id;
        $detailRequest->conversationId = 1;
        try {
            $endpoints->getAgentConnectionChatConversation($detailRequest);
            self::fail('one conversation is not found before the schema');
        } catch (NotFoundException $notFound) {
            self::assertSame('chat_schema_not_applied', $notFound->getMessage());
        }
    }

    // --- helpers ---

    /** The schema of 0.32: the new columns of addresses and threads dropped, the table of the chat messages dropped */
    protected function dropTheChatSchema(): void
    {
        $connection = EntityManagerFactory::getInstance()->getConnection();
        foreach ([
            [(string)DBAgentConnectionAddressModel::getTableName(), AgentConnectionChatSchemaService::ADDRESS_COLUMNS],
            [(string)DBAgentConnectionThreadModel::getTableName(), AgentConnectionChatSchemaService::THREAD_COLUMNS],
        ] as [$tableName, $columnNames]) {
            // the indexes over a new column go with it (MariaDB refuses to drop a column of a composite index)
            foreach ($connection->createSchemaManager()->listTableIndexes($tableName) as $index) {
                if (!$index->isPrimary() && array_intersect(array_map('strtolower', $index->getColumns()), array_map('strtolower', $columnNames)) !== []) {
                    $connection->executeStatement($this->isPostgres()
                        ? 'DROP INDEX ' . $connection->quoteIdentifier($index->getName())
                        : 'DROP INDEX ' . $connection->quoteIdentifier($index->getName()) . ' ON ' . $connection->quoteIdentifier($tableName));
                }
            }
            foreach ($columnNames as $columnName) {
                $connection->executeStatement('ALTER TABLE ' . $connection->quoteIdentifier($tableName) . ' DROP COLUMN ' . $connection->quoteIdentifier($columnName));
            }
        }
        $connection->executeStatement('DROP TABLE ' . $connection->quoteIdentifier((string)DBAgentConnectionThreadMessageModel::getTableName()));
    }

    protected function storeConnection(string $provider, string $ownership, string $displayName): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->provider = $provider;
        $agentConnection->ownership = $ownership;
        $agentConnection->accountId = $ownership === AgentConnection::OWNERSHIP_ACCOUNT_GRANTED ? self::ACCOUNT_ID : null;
        $agentConnection->displayName = $displayName;
        $agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        $agentConnection->update();
        return $agentConnection;
    }

    protected function releaseApprovalChannel(): AgentConnectionAddress
    {
        $this->slackConnection->addresses = AgentConnectionAddresses::newInstance();
        return $this->getConnectsService()->upsertAddress($this->slackConnection, self::CHANNEL_ID, 'approvals', AgentConnectionAddress::BEHAVIOUR_WATCH, AgentConnectionAddress::USE_APPROVALS, AgentConnectionAddress::AUDIENCE_INTERNAL, null, null);
    }

    protected function getChatSchemaService(): AgentConnectionChatSchemaService
    {
        /** @var AgentConnectionChatSchemaService $agentConnectionChatSchemaService */
        $agentConnectionChatSchemaService = DDDService::instance()->getService(AgentConnectionChatSchemaService::class);
        return $agentConnectionChatSchemaService;
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        return $agentConnectionsService;
    }

    protected function getConnectsService(): AgentConnectionConnectsService
    {
        /** @var AgentConnectionConnectsService $agentConnectionConnectsService */
        $agentConnectionConnectsService = DDDService::instance()->getService(AgentConnectionConnectsService::class);
        return $agentConnectionConnectsService;
    }
}
