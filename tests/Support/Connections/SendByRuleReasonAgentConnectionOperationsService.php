<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;

/**
 * The SEND_BY_RULE check of the real gate with its reads fixed: no recipient is internal, the run is attended unless
 * `$isUnattended`, the conversation is a shared chat thread when `$isSharedChatThread`, and the turn read text of third
 * parties when `$untrustedSignalLabels` names any. Whether members of the space read the conversation is not asked
 * at all: the rule no longer depends on it.
 */
class SendByRuleReasonAgentConnectionOperationsService extends AgentConnectionOperationsService
{
    public bool $isUnattended = false;

    public bool $isSharedChatThread = false;

    /** @var string[] */
    public array $untrustedSignalLabels = [];

    public function findReasonOfRule(AgentConnectionOperation $agentConnectionOperation): ?string
    {
        return $this->findReasonSendByRuleDoesNotCover($agentConnectionOperation);
    }

    public function findReasonAsked(AgentConnectionOperation $agentConnectionOperation): ?string
    {
        return $this->findReasonSendByRuleAsked($agentConnectionOperation);
    }

    protected function areAllRecipientsInternal(AgentConnectionOperation $agentConnectionOperation): bool
    {
        return false;
    }

    public function isRunUnattended(AgentConnectionOperation $agentConnectionOperation): bool
    {
        return $this->isUnattended;
    }

    protected function isInSharedChatThread(AgentConnectionOperation $agentConnectionOperation): bool
    {
        return $this->isSharedChatThread;
    }

    protected function isReadByOthers(AgentConnectionOperation $agentConnectionOperation): bool
    {
        throw new \LogicException('the SEND_BY_RULE check no longer asks whether others read the conversation');
    }

    /** @return string[] */
    protected function findUntrustedSignalLabelsOfOperation(AgentConnectionOperation $agentConnectionOperation): array
    {
        return $this->untrustedSignalLabels;
    }
}
