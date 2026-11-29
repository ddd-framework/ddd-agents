<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Agent\Context\CompactionThresholdBreakdown;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * The header of one inspected conversation: who and what it is, its model and run settings, what its tree cost, how
 * far its run is, its task plan, how full its context is.
 */
class AgentInspectConversationHeader extends ValueObject
{
    /** @var int The conversation */
    public int $aiConversationId = 0;

    /** @var int|null The root of the tree of a sub-agent's conversation */
    public ?int $rootConversationId = null;

    /** @var int|null The message of the parent that started this sub-agent */
    public ?int $delegatedFromMessageId = null;

    /** @var int|null The account the conversation belongs to */
    public ?int $accountId = null;

    /** @var int|null The agent space the conversation works for */
    public ?int $agentSpaceId = null;

    /** @var string|null The title of the conversation's summary */
    public ?string $title = null;

    /** @var string|null The purpose of the conversation */
    public ?string $purposeName = null;

    /** @var string|null The initiator type; null for a conversation the owner started */
    public ?string $initiatorType = null;

    /** @var int|null The schedule that started the conversation */
    public ?int $scheduleId = null;

    /** @var DateTime|null When the conversation was created */
    public ?DateTime $created = null;

    /** @var DateTime|null The last inbound message */
    public ?DateTime $lastInboundMessageAt = null;

    /** @var string|null The model of the newest model call */
    public ?string $modelName = null;

    /** @var string|null The model of the newest model call in words: the catalog's display name, else the name in words */
    public ?string $modelLabel = null;

    /** @var string|null The model override stored on the conversation */
    public ?string $modelNameOverride = null;

    /** @var string|null The reasoning effort of the newest model call */
    public ?string $reasoningEffort = null;

    /** @var int Run settings an admin set on this conversation */
    public int $runSettingsOverrideCount = 0;

    /** @var bool Whether the budget check is lifted for this conversation */
    public bool $budgetBypass = false;

    /** @var bool Whether the conversation stores the whole sent payload of its model calls */
    public bool $storesFullRequestSnapshots = false;

    /** @var float What the tree cost, overhead included: the sum of {@see $modelCallsCostInUSD}, {@see $toolExecutionCostInUSD}, {@see $overheadCostInUSD} and {@see $subAgentsCostInUSD} */
    public float $treeCostInUSD = 0.0;

    /** @var float What the model calls of the conversation itself cost */
    public float $modelCallsCostInUSD = 0.0;

    /** @var float What the tool executions of the conversation itself booked */
    public float $toolExecutionCostInUSD = 0.0;

    /** @var float The overhead booked on the conversation itself (decision calls, summary, compaction); never per step */
    public float $overheadCostInUSD = 0.0;

    /** @var float What the other conversations of the tree cost (sub-agents, supervisor), their overhead included; 0 for a sub-agent's conversation */
    public float $subAgentsCostInUSD = 0.0;

    /** @var float The overhead part of {@see $treeCostInUSD} */
    public float $treeOverheadCostsInUSD = 0.0;

    /** @var int Input tokens of the tree */
    public int $treeInputTokens = 0;

    /** @var int Output tokens of the tree */
    public int $treeOutputTokens = 0;

    /** @var int Cached input tokens of the tree */
    public int $treeCachedInputTokens = 0;

    /** @var int Conversations of the tree (itself, sub-agents, supervisor) */
    public int $treeConversationCount = 0;

    /** @var int Turns of the conversation: the messages that started one */
    public int $turnCount = 0;

    /** @var int Model calls of the conversation itself */
    public int $modelCallCount = 0;

    /** @var int Tool calls of the conversation itself */
    public int $toolCallCount = 0;

    /** @var int Failed tool calls and error rows of the conversation itself */
    public int $failedRowCount = 0;

    /** @var int Rows of the conversation itself */
    public int $messageCount = 0;

    /** @var string|null The run state */
    public ?string $runState = null;

    /** @var bool Whether the conversation holds a live turn */
    public bool $isRunLive = false;

    /** @var DateTime|null The heartbeat of the run that holds the conversation */
    public ?DateTime $runHeartbeatAt = null;

    /** @var int Attempts to resume the run */
    public int $resumeAttempts = 0;

    /** @var string|null The title of the open task plan */
    public ?string $taskPlanTitle = null;

    /** @var int|null Items of the task plan */
    public ?int $taskPlanItemCount = null;

    /** @var int|null Open top-level items of the task plan (neither done nor blocked) */
    public ?int $taskPlanOpenItemCount = null;

    /** @var int|null Done top-level items of the task plan (done or does not apply) */
    public ?int $taskPlanDoneItemCount = null;

    /** @var int|null Blocked top-level items of the task plan */
    public ?int $taskPlanBlockedItemCount = null;

    /**
     * @var AgentTraceTaskPlanItems|null The items of the task plan with their state: the open plan, or the newest plan
     *                                   snapshot of the messages once the plan is closed
     */
    public ?AgentTraceTaskPlanItems $taskPlanItems = null;

    /** @var bool True when the plan figures come from the newest snapshot of a plan that is no longer open */
    public bool $isTaskPlanClosed = false;

    /** @var int|null Input tokens of the newest model call: how full the context is */
    public ?int $contextTokens = null;

    /** @var int|null The tokens at which the conversation is compacted */
    public ?int $contextThresholdTokens = null;

    /** @var float|null {@see $contextTokens} as a share of {@see $contextThresholdTokens}, 0–100 and above */
    public ?float $contextFillPercent = null;

    /** @var CompactionThresholdBreakdown|null Which compaction threshold applies and why */
    public ?CompactionThresholdBreakdown $compactionThreshold = null;

    /** @var int Compaction nodes of the conversation */
    public int $compactionNodeCount = 0;

    /** @var int Skills loaded at the newest row that carries a set */
    public int $loadedSkillCount = 0;

    /** @var int Tools loaded at the newest row that carries a set */
    public int $loadedToolCount = 0;
}
