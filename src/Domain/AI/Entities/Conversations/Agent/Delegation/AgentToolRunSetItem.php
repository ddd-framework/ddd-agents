<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Delegation;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Files\Images\AgentImageCallAhead;

/**
 * One item a set run holds ({@see \DDD\Domain\AI\Services\Conversations\Agent\AgentToolRunSetsService}): the tool
 * run's conversation, the run claim the set run won for it (the item's lease), its tool call, and the provider call
 * started ahead of its turn.
 *
 * Process state of the set run, never serialized or persisted, and therefore not a DDD value object.
 */
class AgentToolRunSetItem
{
    /** @var float When the set run claimed the item (`microtime(true)`): the start of the tool run's time limit */
    public float $claimedAt;

    /** @var AgentImageCallAhead|null The provider call started ahead; null before the start and during the pause before the one more try */
    public ?AgentImageCallAhead $agentImageCallAhead = null;

    /** @var float The moment the call may start again after a failed first try (`microtime(true)`; 0 = at once) */
    public float $startNotBefore = 0.0;

    /** @var bool Whether the one more try of a failed call was spent */
    public bool $isRetrySpent = false;

    public function __construct(
        /** @var AIConversation The tool run's conversation */
        public AIConversation $conversation,
        /** @var string The run token of the set run's claim */
        public string $runToken,
        /** @var string The tool the item runs */
        public string $toolName,
        /** @var array<string, mixed> The tool call's arguments (a tool-call document) */
        public array $toolArguments
    ) {
        $this->claimedAt = microtime(true);
    }

    /** The tool run's conversation id */
    public function getConversationId(): int
    {
        return (int)$this->conversation->id;
    }

    /** Whether the item's turn can run now: its call started ahead settled (images, a failure or a refused start) */
    public function isReadyForItsTurn(): bool
    {
        return $this->agentImageCallAhead !== null && $this->agentImageCallAhead->isSettled();
    }

    /** Whether its call is due to start (not started yet, and any pause before the one more try is over) */
    public function isCallDueToStart(float $now): bool
    {
        return $this->agentImageCallAhead === null && $this->startNotBefore <= $now;
    }
}
