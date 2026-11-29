<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * A stretch of time in which a conversation waited for its sub-agents: from the first open wait to the moment the last
 * of the overlapping ones ended. Derived from the delegation batches of the conversation and, for a sub-agent whose
 * run has no batch row (a run the conversation's own process drove inline, as a console or an evaluation drive does),
 * from the times of the run itself; {@see $source} says which. An open end means it still waits.
 */
class AgentInspectWaitingWindow extends ValueObject
{
    /** @var string The window comes from delegation batches (the deadline rows of sub-agent runs, fork-join batches) */
    public const string SOURCE_DELEGATION_BATCHES = 'DELEGATION_BATCHES';

    /** @var string The window comes from the times of sub-agent runs that have no batch row */
    public const string SOURCE_SUB_AGENT_RUNS = 'SUB_AGENT_RUNS';

    /** @var string Batches and runs without a batch row overlap in the window */
    public const string SOURCE_BOTH = 'BOTH';

    /** @var DateTime|null When the waiting started */
    public ?DateTime $startedAt = null;

    /** @var DateTime|null When the waiting ended; null while it lasts */
    public ?DateTime $endedAt = null;

    /** @var int[] The batches of the window */
    public array $delegationBatchIds = [];

    /** @var int[] The `delegate` call messages whose runs without a batch row lie in the window */
    public array $delegateCallMessageIds = [];

    /** @var string What the window was derived from: one of the SOURCE_* constants */
    public string $source = self::SOURCE_DELEGATION_BATCHES;

    /**
     * Adds what one wait contributes to the window: its batch or its `delegate` call message, and the source.
     *
     * @param int|null $delegationBatchId the batch of the wait; null for the run of a sub-agent without a batch row
     * @param int|null $delegateCallMessageId the `delegate` call message of such a run; null for a batch
     * @return void
     */
    public function addWait(?int $delegationBatchId, ?int $delegateCallMessageId): void
    {
        $isFirstWait = $this->delegationBatchIds === [] && $this->delegateCallMessageIds === [];
        $sourceOfWait = $delegateCallMessageId !== null ? self::SOURCE_SUB_AGENT_RUNS : self::SOURCE_DELEGATION_BATCHES;
        if ($delegationBatchId !== null && !in_array($delegationBatchId, $this->delegationBatchIds, true)) {
            $this->delegationBatchIds[] = $delegationBatchId;
        }
        if ($delegateCallMessageId !== null && !in_array($delegateCallMessageId, $this->delegateCallMessageIds, true)) {
            $this->delegateCallMessageIds[] = $delegateCallMessageId;
        }
        if ($isFirstWait) {
            $this->source = $sourceOfWait;
        } elseif ($this->source !== $sourceOfWait) {
            $this->source = self::SOURCE_BOTH;
        }
    }
}
