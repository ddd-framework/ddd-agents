<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Entities\Connections\AgentConnectionTrigger;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionExpiredException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionGrantRevokedException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Tests\Agents\Support\Connections\BoardAgentConnectionsService;
use DDD\Tests\Agents\Support\Connections\FailingChatAgentConnectionAdapter;
use DDD\Tests\Agents\Support\Connections\FailingPollTriggersRunService;
use DDD\Tests\Agents\Support\Connections\RecordingThreadRepliesService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The callers outside the connection gate (the trigger poll, the thread reply) follow the gate's one rule
 * (`AgentConnectionsService::recordProviderCallFailure()`): a refused login counts until the connection pauses, a
 * revoked grant marks it GRANT_REVOKED, an ended access EXPIRED — the polls stop instead of running forever.
 */
class AgentConnectionFailuresOutsideTheGateTest extends UnitTestCase
{
    public function testAnImapTriggerWhoseLoginIsRefusedFiveTimesPausesAndStopsPolling(): void
    {
        $triggersRunService = new FailingPollTriggersRunService();
        $agentConnection = $this->addConnection($triggersRunService->boardConnectionsService, 41, AgentConnection::PROVIDER_IMAP);
        $agentConnectionTrigger = $this->buildTrigger(41);
        $triggersRunService->activeTriggers->add($agentConnectionTrigger);
        $triggersRunService->mailAdapter->searchFailure = new AgentConnectionRefusedException('The IMAP server refused the login.');

        for ($poll = 1; $poll <= 5; $poll++) {
            self::assertSame(['trigger 8: failed: The IMAP server refused the login.'], $triggersRunService->pollMailTriggers());
        }
        self::assertSame(5, $agentConnection->consecutiveErrorCount);
        self::assertSame(AgentConnection::STATUS_PAUSED, $agentConnection->status, 'a changed password stops the polls');
        self::assertSame(['trigger 8: connection not usable'], $triggersRunService->pollMailTriggers());
    }

    public function testARevokedGrantInATriggerPollMarksTheConnection(): void
    {
        $triggersRunService = new FailingPollTriggersRunService();
        $agentConnection = $this->addConnection($triggersRunService->boardConnectionsService, 42, AgentConnection::PROVIDER_GOOGLE);
        $agentConnectionTrigger = $this->buildTrigger(42);
        $triggersRunService->activeTriggers->add($agentConnectionTrigger);
        $triggersRunService->mailAdapter->searchFailure = new AgentConnectionGrantRevokedException('Google refused the refresh (invalid_grant): connect again.');

        $triggersRunService->pollMailTriggers();

        self::assertSame(AgentConnection::STATUS_GRANT_REVOKED, $agentConnection->status);
        self::assertTrue($agentConnection->needsReconnect());
        self::assertSame(0, $agentConnection->consecutiveErrorCount, 'a status, not an error count');
    }

    public function testAThreadReplyWithAnExpiredTokenMarksTheConnectionExpired(): void
    {
        $threadRepliesService = new RecordingThreadRepliesService(new FailingChatAgentConnectionAdapter(new AgentConnectionExpiredException('No refresh token: connect again.')));
        $agentConnection = $this->addConnection($threadRepliesService->boardConnectionsService, 43, AgentConnection::PROVIDER_SLACK);
        $assistantMessage = AIConversationMessage::newInstance();
        $assistantMessage->indexInConversation = 3;
        $assistantMessage->messageType = AIConversationMessage::MESSAGE_TEXT;
        $assistantMessage->authorType = AIConversationMessage::AUTHOR_ASSISTANT;
        $assistantMessage->message = 'The order ships tomorrow.';
        $threadRepliesService->conversationMessages->add($assistantMessage);
        $agentConnectionThread = AgentConnectionThread::newInstance();
        $agentConnectionThread->id = 5;
        $agentConnectionThread->agentConnectionId = 43;
        $agentConnectionThread->externalChannelId = 'C1';
        $agentConnectionThread->externalThreadId = '1.0';
        $conversation = AIConversation::newInstance();
        $conversation->id = 60;

        $threadRepliesService->postNewAnswers($conversation, $agentConnectionThread);

        self::assertSame(AgentConnection::STATUS_EXPIRED, $agentConnection->status);
        self::assertSame(1, $threadRepliesService->answersOwedAgain, 'the answer stays owed');
    }

    protected function addConnection(BoardAgentConnectionsService $boardConnectionsService, int $connectionId, string $provider): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = $connectionId;
        $agentConnection->displayName = 'Mailbox ' . $connectionId;
        $agentConnection->provider = $provider;
        $agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $agentConnection->accountId = 4;
        $agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        $boardConnectionsService->connectionsById[$connectionId] = $agentConnection;
        $agentConnectionPermission = AgentConnectionPermission::newInstance();
        $agentConnectionPermission->id = $connectionId;
        $agentConnectionPermission->agentConnectionId = $connectionId;
        $agentConnectionPermission->capability = AgentConnectionPermission::CAPABILITY_MAIL;
        $agentConnectionPermission->level = AgentConnectionPermission::LEVEL_READ;
        $boardConnectionsService->permissions->add($agentConnectionPermission);
        return $agentConnection;
    }

    protected function buildTrigger(int $connectionId): AgentConnectionTrigger
    {
        $agentConnectionTrigger = AgentConnectionTrigger::newInstance();
        $agentConnectionTrigger->id = 8;
        $agentConnectionTrigger->agentConnectionId = $connectionId;
        $agentConnectionTrigger->accountId = 4;
        $agentConnectionTrigger->eventKind = AgentConnectionTrigger::EVENT_NEW_MAIL;
        $agentConnectionTrigger->active = true;
        return $agentConnectionTrigger;
    }
}
