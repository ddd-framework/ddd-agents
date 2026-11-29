<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The delegation view of one conversation: its sub-agents with their runs, the model, the cost and the tokens of each,
 * its delegation batches, and the windows in which it waited for them. Every time is absolute, so a client can draw
 * the conversation and its sub-agents as lanes on one time axis.
 */
class AgentInspectDelegationTree extends ValueObject
{
    /** @var int|null The conversation */
    public ?int $aiConversationId = null;

    /** @var string|null The run state of the conversation at the read */
    public ?string $runState = null;

    /** @var AgentTraceSubAgents The sub-agents the conversation started, in the order of their `delegate` calls */
    public AgentTraceSubAgents $subAgents;

    /** @var AgentInspectDelegationBatches The delegation batches of the conversation, oldest first */
    public AgentInspectDelegationBatches $batches;

    /** @var AgentInspectWaitingWindows The windows in which the conversation waited for sub-agents, oldest first */
    public AgentInspectWaitingWindows $waitingWindows;

    /**
     * @var string|null What {@see $waitingWindows} were derived from: one of the {@see AgentInspectWaitingWindow}
     *     SOURCE_* constants (the batches, the times of sub-agent runs without a batch row, or both); null without a
     *     window. A conversation whose sub-agents ran inline has no batch ({@see $batches} is empty) and still waited.
     */
    public ?string $waitingWindowSource = null;

    public function __construct()
    {
        parent::__construct();
        $this->subAgents = new AgentTraceSubAgents();
        $this->batches = new AgentInspectDelegationBatches();
        $this->waitingWindows = new AgentInspectWaitingWindows();
    }
}
