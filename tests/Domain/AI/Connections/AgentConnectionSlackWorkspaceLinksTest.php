<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionAddress;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessage;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessages;
use DDD\Domain\AI\Libs\Connections\Slack\SlackWorkspaceLinks;
use DDD\Domain\AI\Services\Conversations\Trace\AgentTraceChatFactsService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use PHPUnit\Framework\TestCase;

/**
 * Links into Slack open in the conversation's workspace, never through `app_redirect`; the analysis counts what the
 * agent read along between two rounds; a watched conversation names until when it is watched.
 */
class AgentConnectionSlackWorkspaceLinksTest extends TestCase
{
    public function testLinksCarryTheWorkspace(): void
    {
        $this->assertSame('https://team-one.slack.com/archives/C0123', SlackWorkspaceLinks::buildChannelLink('https://team-one.slack.com/', 'C0123'));
        $this->assertSame('https://team-one.slack.com/archives/C0123/p1733752920001200', SlackWorkspaceLinks::buildMessageLink('https://team-one.slack.com/', 'C0123', '1733752920.001200'));
        $this->assertSame(
            'https://team-one.slack.com/archives/C0123/p1733753460000300?thread_ts=1733752920.001200&cid=C0123',
            SlackWorkspaceLinks::buildMessageLink('https://team-one.slack.com/', 'C0123', '1733753460.000300', '1733752920.001200')
        );
    }

    public function testAnUnknownOrForeignWorkspaceGivesNoLink(): void
    {
        $this->assertNull(SlackWorkspaceLinks::buildChannelLink(null, 'C0123'));
        $this->assertNull(SlackWorkspaceLinks::buildChannelLink('', 'C0123'));
        $this->assertNull(SlackWorkspaceLinks::buildChannelLink('https://evil.example.com/', 'C0123'));
        $this->assertNull(SlackWorkspaceLinks::buildChannelLink('http://team-one.slack.com/', 'C0123'));
        $this->assertNull(SlackWorkspaceLinks::buildMessageLink('https://team-one.slack.com/', 'C0123', 'not-a-time'));
        $this->assertNull(SlackWorkspaceLinks::buildChannelLink('https://team-one.slack.com/', 'C01/../x'));
    }

    public function testReadAlongIsCountedAfterItsRound(): void
    {
        $threadMessages = new AgentConnectionThreadMessages();
        $message1 = static::buildMessage(1, AgentConnectionThreadMessage::MARKER_READ_SILENT, 'Before', null);
        $threadMessages->add($message1);
        $message2 = static::buildMessage(2, AgentConnectionThreadMessage::MARKER_MENTION, 'Asker', 3);
        $threadMessages->add($message2);
        $message3 = static::buildMessage(3, AgentConnectionThreadMessage::MARKER_AGENT_POST, null, 7);
        $threadMessages->add($message3);
        $message4 = static::buildMessage(4, AgentConnectionThreadMessage::MARKER_READ_SILENT, 'Reader', 8);
        $threadMessages->add($message4);
        $message5 = static::buildMessage(5, AgentConnectionThreadMessage::MARKER_READ_SILENT, 'Other', 9);
        $threadMessages->add($message5);
        $message6 = static::buildMessage(6, AgentConnectionThreadMessage::MARKER_MENTION, 'Asker', 10);
        $threadMessages->add($message6);

        $readAlongByRequestIndex = AgentTraceChatFactsService::collectReadAlongAfterRequests($threadMessages);

        $this->assertSame(1, $readAlongByRequestIndex->count());
        $readAlongAfterRequest = $readAlongByRequestIndex->getAfterRequestIndex(3);
        $this->assertNotNull($readAlongAfterRequest);
        $this->assertSame(2, $readAlongAfterRequest->messageCount);
        $this->assertSame('Reader', $readAlongAfterRequest->firstAuthorName);
        $this->assertSame(4, $readAlongAfterRequest->firstThreadMessageId);
    }

    public function testAWatchedConversationNamesItsEnd(): void
    {
        $agentConnectionThread = new AgentConnectionThread();
        $agentConnectionThread->scope = AgentConnectionThread::SCOPE_THREAD;
        $agentConnectionThread->lastAgentActivityAt = new DateTime('2026-01-05 14:12:00');
        $agentConnectionAddress = new AgentConnectionAddress();
        $agentConnectionAddress->behaviour = AgentConnectionAddress::BEHAVIOUR_WATCH;
        $agentConnectionAddress->watchCooldownMinutes = 60;

        $this->assertSame('2026-01-05 15:12', $agentConnectionThread->findWatchEnd($agentConnectionAddress)?->format('Y-m-d H:i'));

        $agentConnectionAddress->behaviour = AgentConnectionAddress::BEHAVIOUR_ALWAYS;
        $this->assertNull($agentConnectionThread->findWatchEnd($agentConnectionAddress));

        $agentConnectionAddress->behaviour = AgentConnectionAddress::BEHAVIOUR_WATCH;
        $agentConnectionThread->endedAt = new DateTime('2026-01-05 15:00:00');
        $this->assertNull($agentConnectionThread->findWatchEnd($agentConnectionAddress));
    }

    protected static function buildMessage(int $id, string $marker, ?string $authorName, ?int $conversationMessageIndex): AgentConnectionThreadMessage
    {
        $agentConnectionThreadMessage = new AgentConnectionThreadMessage();
        $agentConnectionThreadMessage->id = $id;
        $agentConnectionThreadMessage->marker = $marker;
        $agentConnectionThreadMessage->authorName = $authorName;
        $agentConnectionThreadMessage->conversationMessageIndex = $conversationMessageIndex;
        $agentConnectionThreadMessage->triggersTurn = in_array($marker, AgentConnectionThreadMessage::TURN_MARKERS, true);
        $agentConnectionThreadMessage->postedAt = new DateTime('2026-01-05 14:0' . $id . ':00');
        return $agentConnectionThreadMessage;
    }
}
