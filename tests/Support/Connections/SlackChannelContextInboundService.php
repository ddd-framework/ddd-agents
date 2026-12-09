<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionInbound;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAddress;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Services\Connections\Adapters\ChatChannelHistoryAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionInboundService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;

/**
 * The context of a new top-level chat conversation without a database: the history adapter, the author names and the
 * connections service are given, the read-along signal is recorded instead of appended.
 */
class SlackChannelContextInboundService extends AgentConnectionInboundService
{
    public ?ChatChannelHistoryAgentConnectionAdapter $historyAdapter = null;

    /** @var array<string, string> the provider's display name per external user id */
    public array $displayNamesByUserId = [];

    /** @var array<int, array{0: int, 1: string}> every appended read-along (untrusted) signal as [conversation id, text] */
    public array $injectedSignals = [];

    /** @var array<int, array{0: int, 1: string}> every appended trusted context signal as [conversation id, text] */
    public array $injectedTrustedSignals = [];

    /** @var array<string, int> the stored account link per external user id */
    public array $linkedAccountIdsByUserId = [];

    /** @var int|null the channel messages to read; null = the setting */
    public static ?int $maximumMessages = null;

    public function __construct(public SlackColleagueErrorCountingConnectionsService $agentConnectionsService)
    {
    }

    public function addContext(AgentConnection $agentConnection, AgentConnectionInbound $inbound, AgentConnectionThread $agentConnectionThread): int
    {
        return $this->addChannelContextToNewConversation($agentConnection, $inbound, $agentConnectionThread, null);
    }

    public static function getChannelContextMaximumMessages(): int
    {
        return static::$maximumMessages ?? parent::getChannelContextMaximumMessages();
    }

    protected function injectReadAlongSignal(int $aiConversationId, string $signalText): ?AIConversationMessage
    {
        $this->injectedSignals[] = [$aiConversationId, $signalText];
        $signalMessage = AIConversationMessage::newInstance();
        $signalMessage->message = $signalText;
        return $signalMessage;
    }

    protected function injectTrustedChannelContextSignal(int $aiConversationId, string $signalText): ?AIConversationMessage
    {
        $this->injectedTrustedSignals[] = [$aiConversationId, $signalText];
        $signalMessage = AIConversationMessage::newInstance();
        $signalMessage->message = $signalText;
        return $signalMessage;
    }

    public function findStoredLinkedAccountId(AgentConnection $agentConnection, string $externalUserId): ?int
    {
        return $this->linkedAccountIdsByUserId[$externalUserId] ?? null;
    }

    protected function findChannelHistoryAdapter(AgentConnection $agentConnection): ?ChatChannelHistoryAgentConnectionAdapter
    {
        return $this->historyAdapter;
    }

    protected function findAuthorName(AgentConnection $agentConnection, string $externalUserId): ?string
    {
        return $this->displayNamesByUserId[$externalUserId] ?? null;
    }

    public function buildChannelLabel(?AgentConnectionAddress $agentConnectionAddress, string $channelId): string
    {
        return '#int-support';
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        return $this->agentConnectionsService;
    }
}
