<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\ToolRunCosts;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\MCPPackages\ToolResult;
use DDD\Domain\AI\Entities\UsageLogs\AIUsageBookedCosts;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationDelegationToolRunService;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;

/** A tool run whose call books a fixed picture price, as the executor records it on the call; failing tries are scripted. */
class PricedToolRunServiceDouble extends AIConversationDelegationToolRunService
{
    public float $pricePerCallInUsd = 0.04;

    /** @var int The tries that fail before one succeeds (a failed try is still paid) */
    public int $failingTries = 0;

    public int $executedTries = 0;

    /** @var int|null The pause of the one more try; null = no retry */
    public ?int $retryPauseSeconds = null;

    public InMemoryToolRunMessagesServiceDouble $inMemoryToolRunMessagesService;

    public function __construct()
    {
        $this->inMemoryToolRunMessagesService = new InMemoryToolRunMessagesServiceDouble();
    }

    protected function executeToolRunToolCall(ToolCall $toolCall, AIConversation $conversation): ToolResult
    {
        $this->executedTries++;
        $aIUsageBookedCosts = new AIUsageBookedCosts();
        $aIUsageBookedCosts->addBookedCost('ArgusImageGeneration', $this->pricePerCallInUsd);
        $toolCall->applyExecutionCosts($aIUsageBookedCosts);
        $tryFails = $this->executedTries <= $this->failingTries;
        return new ToolResult($tryFails ? 'The provider failed.' : 'Generated 1 picture: work/cards/lion.png', $tryFails);
    }

    public function findRetryPauseSecondsOfFailedToolRun(string $toolName, float $secondsSpent): ?int
    {
        return $this->retryPauseSeconds;
    }

    protected function isRetryOfToolRunSpentBySetRun(AIConversation $conversation): bool
    {
        return false;
    }

    protected function pauseBeforeRetryOfToolRun(int $pauseSeconds): void
    {
    }

    protected function messagesService(): AIConversationMessagesService
    {
        return $this->inMemoryToolRunMessagesService;
    }
}
