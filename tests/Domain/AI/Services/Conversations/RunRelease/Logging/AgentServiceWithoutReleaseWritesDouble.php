<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\RunRelease\Logging;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentRun;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\AIConversationAgentService;

/**
 * The agent service whose release writes nothing (no database): the space check and its log line run for real;
 * {@see releaseRunOfUnusableAgentSpaceForTest()} reaches the protected release.
 */
class AgentServiceWithoutReleaseWritesDouble extends AIConversationAgentService
{
    public int $releaseCount = 0;

    protected function releaseScopeNotEligible(AgentRun $agentRun, AIConversation $conversation, string $runToken, ?bool $scopeGoneForGood = null, ?string $suppressionReason = null): void
    {
        $this->releaseCount++;
    }

    public function releaseRunOfUnusableAgentSpaceForTest(AgentRun $agentRun, AIConversation $conversation, string $runToken): bool
    {
        return $this->releaseRunOfUnusableAgentSpace($agentRun, $conversation, $runToken);
    }
}
