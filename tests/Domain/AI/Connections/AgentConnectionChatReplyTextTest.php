<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Services\Connections\AgentConnectionThreadRepliesService;
use DDD\Tests\Agents\Support\Connections\PostRecordingThreadRepliesService;
use DDD\Tests\Agents\Support\Connections\RecordingChatPostsAgentConnectionAdapter;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The agent's answer in a chat thread (Slack) is the text the web shows: the model's `{preCallMessage}` protocol token
 * never reaches the chat, and a status line that an answer follows in the same batch is not posted.
 */
class AgentConnectionChatReplyTextTest extends UnitTestCase
{
    public function testThePreCallMarkerNeverReachesTheChat(): void
    {
        self::assertSame('Ich lade jetzt die Zahlen', AgentConnectionThreadRepliesService::buildPostTextOfMessage($this->buildAssistantText(1, AIConversationMessage::PRE_CALL_MESSAGE_MARKER . ' Ich lade jetzt die Zahlen')));
        self::assertSame('Einen Moment bitte', AgentConnectionThreadRepliesService::buildPostTextOfMessage($this->buildAssistantText(1, '{ "preCallMessage": "Einen Moment bitte" }')), 'the mangled JSON form too');
        self::assertSame('', AgentConnectionThreadRepliesService::buildPostTextOfMessage($this->buildAssistantText(1, AIConversationMessage::PRE_CALL_MESSAGE_MARKER)));
    }

    public function testAStatusLineFollowedByAnAnswerIsNotPostedAndNoPostCarriesTheMarker(): void
    {
        $chatAdapter = new RecordingChatPostsAgentConnectionAdapter();
        $threadRepliesService = new PostRecordingThreadRepliesService($chatAdapter);
        $this->addSlackConnection($threadRepliesService);
        $statusLine = $this->buildAssistantText(3, AIConversationMessage::PRE_CALL_MESSAGE_MARKER . ' Ich lade jetzt die Zahlen');
        $threadRepliesService->conversationMessages->add($statusLine);
        $answer = $this->buildAssistantText(5, "Es sind 11 Kampagnen.\n" . AIConversationMessage::PRE_CALL_MESSAGE_MARKER . ' Details folgen');
        $threadRepliesService->conversationMessages->add($answer);
        $agentConnectionThread = $this->buildThread();

        $threadRepliesService->postNewAnswers($this->buildConversation(), $agentConnectionThread);

        self::assertCount(1, $chatAdapter->postedTexts, 'the status line before the answer is not posted');
        self::assertStringNotContainsString(AIConversationMessage::PRE_CALL_MESSAGE_MARKER, $chatAdapter->postedTexts[0]);
        self::assertStringStartsWith('Es sind 11 Kampagnen.', $chatAdapter->postedTexts[0]);
        self::assertSame(5, $agentConnectionThread->postedUpToMessageIndex, 'both messages count as handled');
    }

    public function testAStatusLineWithoutAnAnswerAfterItIsPostedWithoutTheMarker(): void
    {
        $chatAdapter = new RecordingChatPostsAgentConnectionAdapter();
        $threadRepliesService = new PostRecordingThreadRepliesService($chatAdapter);
        $this->addSlackConnection($threadRepliesService);
        $statusLine = $this->buildAssistantText(3, AIConversationMessage::PRE_CALL_MESSAGE_MARKER . ' Ich baue die Präsentation');
        $threadRepliesService->conversationMessages->add($statusLine);

        $threadRepliesService->postNewAnswers($this->buildConversation(), $this->buildThread());

        self::assertSame(['Ich baue die Präsentation'], $chatAdapter->postedTexts);
    }

    protected function addSlackConnection(PostRecordingThreadRepliesService $threadRepliesService): void
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = 43;
        $agentConnection->displayName = 'Team chat';
        $agentConnection->provider = AgentConnection::PROVIDER_SLACK;
        $agentConnection->ownership = AgentConnection::OWNERSHIP_AGENT_OWNED;
        $agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        $threadRepliesService->boardConnectionsService->connectionsById[43] = $agentConnection;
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

    protected function buildThread(): AgentConnectionThread
    {
        $agentConnectionThread = AgentConnectionThread::newInstance();
        $agentConnectionThread->id = 5;
        $agentConnectionThread->agentConnectionId = 43;
        $agentConnectionThread->externalChannelId = 'C1';
        $agentConnectionThread->externalThreadId = '1.0';
        return $agentConnectionThread;
    }

    protected function buildConversation(): AIConversation
    {
        $conversation = AIConversation::newInstance();
        $conversation->id = 60;
        return $conversation;
    }
}
