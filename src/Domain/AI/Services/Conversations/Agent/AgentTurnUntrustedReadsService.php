<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\SignalSources\ChatConnectionConversationSignalSource;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolContentTrust;
use DDD\Infrastructure\Services\Service;

/**
 * What third parties wrote that the agent read in the turn of a call — the "untrusted read" the write gate after an
 * untrusted read ({@see \DDD\Presentation\Mcp\Services\MCPToolExecutorService::holdCallAfterUntrustedRead()}) and the
 * chat posts without a yes ({@see \DDD\Presentation\Mcp\Client\Connections\AgentConnectionsChatMCPPackage}) ask about:
 * - the untrusted tools whose calls completed in the current owner turn;
 * - the signals that carry third-party text ({@see isUntrustedReadSignalSource()}: a chat message read along in a
 *   Slack thread, `CHAT_MESSAGE_READ`) appended since the owner turn BEFORE the current one, so a message another person
 *   wrote between two turns of the owner taints the owner's next turn (it never counted as a tool call of that turn).
 */
class AgentTurnUntrustedReadsService extends Service
{
    /** @var string How the read-along chat messages are named in a refusal or a consent line */
    public const string CHAT_READ_ALONG_LABEL = 'chat messages of other people read along';

    /**
     * Everything third parties wrote that the call's turn read: the untrusted tools of the current turn and the
     * signals with third-party text since the previous owner turn, each named once.
     *
     * @return string[]
     */
    public function findUntrustedReadsOfCall(AgentToolCallProvenance $agentToolCallProvenance): array
    {
        return array_values(array_unique([
            ...$this->findUntrustedReadToolNamesOfCurrentTurn($agentToolCallProvenance),
            ...$this->findUntrustedSignalLabelsOfCall($agentToolCallProvenance),
        ]));
    }

    /** Whether the call's turn read anything third parties wrote ({@see findUntrustedReadsOfCall()}) */
    public function hasUntrustedReadInTurnOfCall(AgentToolCallProvenance $agentToolCallProvenance): bool
    {
        return $this->findUntrustedReadsOfCall($agentToolCallProvenance) !== [];
    }

    /**
     * The untrusted tools whose calls completed in the current owner turn (after the owner message the call traces
     * back to), in order, each once.
     *
     * @return string[]
     */
    public function findUntrustedReadToolNamesOfCurrentTurn(AgentToolCallProvenance $agentToolCallProvenance): array
    {
        $conversationMessages = $this->findLoadedMessagesOfCall($agentToolCallProvenance);
        if ($conversationMessages === null) {
            return [];
        }
        $turnStartIndex = $this->findTurnStartIndex($agentToolCallProvenance);
        $untrustedReadToolNames = [];
        foreach ($conversationMessages->getElements() as $conversationMessage) {
            if (($conversationMessage->indexInConversation ?? -1) <= $turnStartIndex || !isset($conversationMessage->toolCall)) {
                continue;
            }
            $toolCall = $conversationMessage->toolCall;
            $calledToolName = (string)($toolCall->name ?? '');
            if ($calledToolName === '' || ($toolCall->status ?? null) !== AIConversationMessage::STATUS_COMPLETED
                || in_array($calledToolName, $untrustedReadToolNames, true)
            ) {
                continue;
            }
            // the call's own verdict (a result that declared its trust); calls stored before it existed: the tool's rule
            if ($toolCall->returnedUntrustedContent ?? MCPToolContentTrust::isUntrustedToolName($calledToolName)) {
                $untrustedReadToolNames[] = $calledToolName;
            }
        }
        return $untrustedReadToolNames;
    }

    /**
     * The labels of the signals with third-party text appended since the owner turn before the current one (read along
     * between the two turns or during the current one); empty when there are none.
     *
     * @return string[]
     */
    public function findUntrustedSignalLabelsOfCall(AgentToolCallProvenance $agentToolCallProvenance): array
    {
        $conversationMessages = $this->findLoadedMessagesOfCall($agentToolCallProvenance);
        if ($conversationMessages === null) {
            return [];
        }
        $previousOwnerTurnIndex = $this->findPreviousOwnerTurnIndex($conversationMessages, $this->findTurnStartIndex($agentToolCallProvenance));
        $signalLabels = [];
        foreach ($conversationMessages->getElements() as $conversationMessage) {
            if (($conversationMessage->indexInConversation ?? -1) <= $previousOwnerTurnIndex) {
                continue;
            }
            $signalSource = $conversationMessage->signalSource ?? null;
            if ($this->isUntrustedReadSignalSource($signalSource)) {
                $signalLabels[$this->buildSignalLabel((string)$signalSource)] = true;
            }
        }
        return array_keys($signalLabels);
    }

    /**
     * Whether a signal of this source carries text third parties wrote. Override point: an application with signal
     * sources of its own that carry foreign text adds them here.
     */
    public function isUntrustedReadSignalSource(?string $signalSource): bool
    {
        return $signalSource === ChatConnectionConversationSignalSource::CHAT_MESSAGE_READ->value;
    }

    /** The name of a signal source in a refusal or a consent line */
    protected function buildSignalLabel(string $signalSource): string
    {
        return $signalSource === ChatConnectionConversationSignalSource::CHAT_MESSAGE_READ->value ? static::CHAT_READ_ALONG_LABEL : $signalSource;
    }

    /** The index of the owner message the call traces back to; -1 without one */
    protected function findTurnStartIndex(AgentToolCallProvenance $agentToolCallProvenance): int
    {
        $sourceUserMessage = $agentToolCallProvenance->sourceUserMessage;
        return $sourceUserMessage !== null && isset($sourceUserMessage->indexInConversation) ? (int)$sourceUserMessage->indexInConversation : -1;
    }

    /** The index of the newest owner text before `$turnStartIndex`; -1 when the current turn is the first */
    protected function findPreviousOwnerTurnIndex(AIConversationMessages $conversationMessages, int $turnStartIndex): int
    {
        if ($turnStartIndex < 0) {
            return -1;
        }
        $previousOwnerTurnIndex = -1;
        foreach ($conversationMessages->getElements() as $conversationMessage) {
            $messageIndex = $conversationMessage->indexInConversation ?? null;
            if ($messageIndex === null || $messageIndex >= $turnStartIndex || !$conversationMessage->isOwnerText()) {
                continue;
            }
            $previousOwnerTurnIndex = max($previousOwnerTurnIndex, (int)$messageIndex);
        }
        return $previousOwnerTurnIndex;
    }

    /** The messages of the call's conversation as the loop holds them (never a lazy load: the loop hands the live set) */
    protected function findLoadedMessagesOfCall(AgentToolCallProvenance $agentToolCallProvenance): ?AIConversationMessages
    {
        if ($agentToolCallProvenance->conversationMessages !== null) {
            return $agentToolCallProvenance->conversationMessages;
        }
        $conversation = $agentToolCallProvenance->conversation;
        return $conversation instanceof AIConversation && isset($conversation->messages) ? $conversation->messages : null;
    }
}
