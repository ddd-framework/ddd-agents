<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAddress;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessage;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreads;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AgentClientContext;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\OwnerDevice;
use DDD\Domain\AI\Services\Connections\AgentConnectionChatSchemaService;
use DDD\Domain\AI\Services\Connections\AgentConnectionInboundService;
use DDD\Domain\AI\Services\Connections\AgentConnectionThreadMessagesService;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationTurnSignalsService;
use DDD\Domain\Base\Repo\DB\DBEntity;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Tests\Agents\Support\Connections\RecordingChatPostsAgentConnectionAdapter;
use DDD\Tests\Agents\Support\Connections\RecordingThreadRepliesService;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * Two persons talk to the agent in the same channel, each in a thread of their own conversation. The agent's answer to
 * the first is read along in the second person's conversation. The turn that posts the answer runs with the rights of
 * the first person, who owns no row of the second conversation: the read-along signal is written past those rights
 * (that one write only), so the record of the post succeeds, the answer is not owed again (no double post) and the
 * rights are back on afterwards. The screening of the text runs with the rights on. The signal goes only into the
 * conversation of the stored, running thread.
 */
class AgentConnectionReadAlongSignalRightsTest extends IntegrationTestCase
{
    protected const int CONNECTION_ID = 43;
    protected const string CHANNEL_ID = 'C0SHARED';
    protected const int FIRST_PERSON_CONVERSATION_ID = 900;
    protected const int SECOND_PERSON_CONVERSATION_ID = 901;

    public function testTheAnswerToOnePersonIsReadAlongInTheSecondPersonsThreadWithoutAFailureOrADoublePost(): void
    {
        $turnSignalsService = $this->buildRightsCheckingTurnSignalsService();
        $this->replaceService(AIConversationTurnSignalsService::class, $turnSignalsService);
        $this->replaceService(AgentConnectionChatSchemaService::class, new class extends AgentConnectionChatSchemaService {
            public function isChatSchemaComplete(): bool
            {
                return true;
            }
        });
        $threadMessagesService = new class extends AgentConnectionThreadMessagesService {
            /** @var AgentConnectionThreadMessage[] */
            public array $persistedMessages = [];

            public function persistMessage(AgentConnectionThreadMessage $agentConnectionThreadMessage): AgentConnectionThreadMessage
            {
                $this->persistedMessages[] = $agentConnectionThreadMessage;
                return $agentConnectionThreadMessage;
            }
        };
        $this->replaceService(AgentConnectionThreadMessagesService::class, $threadMessagesService);
        $secondPersonThread = $this->buildThread(6, self::SECOND_PERSON_CONVERSATION_ID, 77);
        $inboundService = $this->buildInboundServiceWithRunningThreads($secondPersonThread);
        $this->replaceService(AgentConnectionInboundService::class, $inboundService);
        $chatAdapter = new RecordingChatPostsAgentConnectionAdapter();
        $threadRepliesService = new RecordingThreadRepliesService($chatAdapter);
        $threadRepliesService->boardConnectionsService->connectionsById[self::CONNECTION_ID] = $this->buildSlackConnection();
        $answer = $this->buildAssistantText(3, 'Die Mail wurde gesendet.');
        $threadRepliesService->conversationMessages->add($answer);
        $firstPersonThread = $this->buildThread(5, self::FIRST_PERSON_CONVERSATION_ID, 42);
        $rightsAppliedBefore = DBEntity::getApplyRightsRestrictions();
        DBEntity::setApplyRightsRestrictions(true);
        try {
            $threadRepliesService->postNewAnswers($this->buildConversation(), $firstPersonThread);
            $rightsAppliedAfter = DBEntity::getApplyRightsRestrictions();
        } finally {
            DBEntity::setApplyRightsRestrictions($rightsAppliedBefore);
        }

        self::assertSame(['Die Mail wurde gesendet.'], $chatAdapter->postedTexts, 'posted once');
        self::assertSame(0, $threadRepliesService->answersOwedAgain, 'the answer is not owed again (no double post, the cards under it follow)');
        self::assertSame(3, $firstPersonThread->postedUpToMessageIndex);
        self::assertSame([self::SECOND_PERSON_CONVERSATION_ID], $turnSignalsService->signalConversationIds, 'the second person reads the answer along');
        self::assertSame([AgentConnectionThreadMessage::MARKER_AGENT_POST, AgentConnectionThreadMessage::MARKER_READ_SILENT], array_map(static fn (AgentConnectionThreadMessage $message): string => (string)$message->marker, $threadMessagesService->persistedMessages));
        self::assertSame([true], $inboundService->rightsAppliedAtScreening, 'the screening runs with the rights on; only the signal write is lifted');
        self::assertTrue($rightsAppliedAfter, 'the rights apply again after the one signal write');
    }

    public function testAnEndedOrUnknownThreadGetsNoSignalAndTheConversationComesFromTheStoredThread(): void
    {
        $turnSignalsService = $this->buildRightsCheckingTurnSignalsService();
        $this->replaceService(AIConversationTurnSignalsService::class, $turnSignalsService);
        $storedThread = $this->buildThread(6, self::SECOND_PERSON_CONVERSATION_ID, 77);
        $inboundService = $this->buildInboundServiceWithRunningThreads($storedThread);
        $callersThread = $this->buildThread(6, 4711, 77);

        $inboundService->injectReadAlongSignalIntoThread($callersThread, 'Agent: done.');
        $inboundService->injectReadAlongSignalIntoThread($this->buildThread(99, 4712, 77), 'Agent: done.');
        $storedThread->endedAt = new DateTime();
        $inboundService->injectReadAlongSignalIntoThread($storedThread, 'Agent: done.');

        self::assertSame([self::SECOND_PERSON_CONVERSATION_ID], $turnSignalsService->signalConversationIds, 'only the stored running thread, with its own conversation');
    }

    protected function buildRightsCheckingTurnSignalsService(): AIConversationTurnSignalsService
    {
        return new class extends AIConversationTurnSignalsService {
            /** @var int[] */
            public array $signalConversationIds = [];

            public function injectSignal(
                AIConversation $conversation,
                string $signalText,
                string $signalSource = AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK,
                bool $async = true,
                ?OwnerDevice $ownerDevice = null,
                ?AgentClientContext $clientContext = null,
                bool $resumesConversation = true
            ): AIConversationMessage {
                // as the repository does: the posting person owns no row of the other person's conversation
                if (DBEntity::getApplyRightsRestrictions()) {
                    throw new ForbiddenException('Account 42 has no permission to update or create Entity ' . AIConversationMessage::class);
                }
                $this->signalConversationIds[] = (int)$conversation->id;
                return AIConversationMessage::newInstance();
            }
        };
    }

    protected function buildInboundServiceWithRunningThreads(AgentConnectionThread $runningThread): AgentConnectionInboundService
    {
        return new class ($runningThread) extends AgentConnectionInboundService {
            /** @var array<int, AgentConnectionThread> the stored threads by id (what a fresh read finds) */
            public array $storedThreadsById = [];

            /** @var bool[] whether the rights applied while the text was screened */
            public array $rightsAppliedAtScreening = [];

            public function __construct(protected AgentConnectionThread $runningThread)
            {
                $this->storedThreadsById[(int)$runningThread->id] = $runningThread;
            }

            public function findRunningThreadsOfExternalThread(AgentConnection $agentConnection, string $channelId, ?string $externalThreadKey, string $scope): AgentConnectionThreads
            {
                $agentConnectionThreads = new AgentConnectionThreads();
                $agentConnectionThreads->add($this->runningThread);
                return $agentConnectionThreads;
            }

            public function findAddressOfChannel(AgentConnection $agentConnection, string $channelId): ?AgentConnectionAddress
            {
                return null;
            }

            protected function findThreadByIdIgnoringRights(int $agentConnectionThreadId): ?AgentConnectionThread
            {
                return $this->storedThreadsById[$agentConnectionThreadId] ?? null;
            }

            protected function findConversationIgnoringRights(int $aiConversationId): ?AIConversation
            {
                $conversation = AIConversation::newInstance();
                $conversation->id = $aiConversationId;
                return $conversation;
            }

            protected function screenReadAlongSignalText(string $signalText, AIConversation $conversation): string
            {
                $this->rightsAppliedAtScreening[] = DBEntity::getApplyRightsRestrictions();
                return $signalText;
            }
        };
    }

    protected function buildSlackConnection(): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = self::CONNECTION_ID;
        $agentConnection->displayName = 'Team chat';
        $agentConnection->provider = AgentConnection::PROVIDER_SLACK;
        $agentConnection->ownership = AgentConnection::OWNERSHIP_AGENT_OWNED;
        $agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        return $agentConnection;
    }

    protected function buildThread(int $threadId, int $aiConversationId, int $openedByAccountId): AgentConnectionThread
    {
        $agentConnectionThread = AgentConnectionThread::newInstance();
        $agentConnectionThread->id = $threadId;
        $agentConnectionThread->agentConnectionId = self::CONNECTION_ID;
        $agentConnectionThread->aiConversationId = $aiConversationId;
        $agentConnectionThread->openedByAccountId = $openedByAccountId;
        $agentConnectionThread->externalChannelId = self::CHANNEL_ID;
        $agentConnectionThread->externalThreadId = null;
        $agentConnectionThread->scope = AgentConnectionThread::SCOPE_CHANNEL;
        $agentConnectionThread->postedUpToMessageIndex = 0;
        return $agentConnectionThread;
    }

    protected function buildAssistantText(int $index, string $text): AIConversationMessage
    {
        $message = AIConversationMessage::newInstance();
        $message->indexInConversation = $index;
        $message->messageType = AIConversationMessage::MESSAGE_TEXT;
        $message->authorType = AIConversationMessage::AUTHOR_ASSISTANT;
        $message->role = AIConversationMessage::ROLE_ASSISTANT;
        $message->message = $text;
        return $message;
    }

    protected function buildConversation(): AIConversation
    {
        $conversation = AIConversation::newInstance();
        $conversation->id = self::FIRST_PERSON_CONVERSATION_ID;
        return $conversation;
    }
}
