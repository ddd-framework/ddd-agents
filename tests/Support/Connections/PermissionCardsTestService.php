<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionInbound;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessage;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConnectionPermissionRefusalConversationWidget;
use DDD\Domain\AI\Services\Connections\Adapters\Slack\SlackAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionChatPermissionCardsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;

/**
 * The permission cards without a database: the card rows are kept in `$cardMessages`, the refusal of a card is
 * `$refusalWidget`, the thread `$agentConnectionThread`, the adapter the recording one; turns and signals are recorded.
 */
class PermissionCardsTestService extends AgentConnectionChatPermissionCardsService
{
    /** @var AgentConnectionThreadMessage[] */
    public array $cardMessages = [];

    public ?ConnectionPermissionRefusalConversationWidget $refusalWidget = null;

    public ?AgentConnectionThread $agentConnectionThread = null;

    /** @var array<int, string> account id => linked Slack user */
    public array $linkedExternalUserIds = [];

    /** @var array<int, array{accountId: int, text: string}> */
    public array $startedTurns = [];

    /** @var string[] */
    public array $signals = [];

    public function __construct(public SlackAgentConnectionAdapter $slackAdapter, public InMemoryAgentConnectionsService $inMemoryAgentConnectionsService)
    {
    }

    protected function recordCardMessage(AgentConnection $chatConnection, AgentConnectionThread $agentConnectionThread, string $messageId, int $messageIndex, string $title): void
    {
        $cardMessage = AgentConnectionThreadMessage::newInstance();
        $cardMessage->agentConnectionThreadId = (int)$agentConnectionThread->id;
        $cardMessage->aiConversationId = (int)$agentConnectionThread->aiConversationId;
        $cardMessage->externalMessageId = $messageId;
        $cardMessage->marker = AgentConnectionThreadMessage::MARKER_PERMISSION_CARD;
        $cardMessage->conversationMessageIndex = $messageIndex;
        $cardMessage->text = $title;
        $cardMessage->postedAt = new \DDD\Infrastructure\Base\DateTime\DateTime();
        $this->cardMessages[] = $cardMessage;
    }

    protected function claimCardAnswer(AgentConnectionThreadMessage $cardMessage): bool
    {
        if ($cardMessage->marker !== AgentConnectionThreadMessage::MARKER_PERMISSION_CARD) {
            return false;
        }
        $cardMessage->marker = AgentConnectionThreadMessage::MARKER_PERMISSION_CARD_ANSWERED;
        return true;
    }

    protected function findCardedMessageIndexes(AgentConnection $chatConnection, AgentConnectionThread $agentConnectionThread): array
    {
        $cardedIndexes = [];
        foreach ($this->cardMessages as $cardMessage) {
            $cardedIndexes[] = (int)$cardMessage->conversationMessageIndex;
        }
        return $cardedIndexes;
    }

    protected function findCardMessage(AgentConnection $chatConnection, string $messageId): ?AgentConnectionThreadMessage
    {
        foreach (array_reverse($this->cardMessages) as $cardMessage) {
            if ($cardMessage->externalMessageId === $messageId) {
                return $cardMessage;
            }
        }
        return null;
    }

    protected function findRefusalWidget(int $aiConversationId, int $messageIndex): ?ConnectionPermissionRefusalConversationWidget
    {
        return $this->refusalWidget;
    }

    protected function findThreadIgnoringRights(int $agentConnectionThreadId): ?AgentConnectionThread
    {
        return $this->agentConnectionThread;
    }

    protected function findLinkedExternalUserId(AgentConnection $chatConnection, int $accountId): ?string
    {
        return $this->linkedExternalUserIds[$accountId] ?? null;
    }

    protected function findSlackAdapter(AgentConnection $chatConnection): ?SlackAgentConnectionAdapter
    {
        return $this->slackAdapter;
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        return $this->inMemoryAgentConnectionsService;
    }

    protected function signalConversation(int $aiConversationId, string $signalText): void
    {
        $this->signals[] = $signalText;
    }

    protected function useAgentConnection(AgentConnection $chatConnection, AgentConnectionInbound $inbound, ConnectionPermissionRefusalConversationWidget $refusalWidget, AgentConnectionThread $agentConnectionThread, int $accountId): string
    {
        $this->startedTurns[] = ['accountId' => $accountId, 'text' => $this->text('permissions.slack.useAgentConnectionMessage', 'Send it from "%1$s" (connection %2$s).', (string)$refusalWidget->findAgentConnectionName(), (string)$refusalWidget->findAgentConnectionId())];
        return 'permission card: turn with the agent\'s connection ' . $refusalWidget->findAgentConnectionId();
    }

    protected function useOwnAccountOnce(AgentConnection $chatConnection, AgentConnectionInbound $inbound, ConnectionPermissionRefusalConversationWidget $refusalWidget, AgentConnectionThread $agentConnectionThread, int $accountId): string
    {
        $this->startedTurns[] = ['accountId' => $accountId, 'text' => 'own account once ' . $refusalWidget->connectionId];
        return 'permission card: turn on the owner\'s request through connection ' . $refusalWidget->connectionId;
    }
}
