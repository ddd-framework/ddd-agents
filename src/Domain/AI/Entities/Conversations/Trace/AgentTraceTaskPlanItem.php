<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanItem;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanItemAddress;
use DDD\Domain\AI\Entities\Conversations\Messages\RequestSnapshot;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * One item of the task plan after a TASK_PLAN step: where it stands in the plan, its title, its state and what the
 * plan knows about it — the note of its terminal status, whether it waits for the owner, where it came from and how it
 * closes. The fields marked DEBUG are filled at the debug level only ({@see fromItemAddress()}): the agent's own
 * instruction, the seeded declarations, the skills and the platform's message records.
 */
class AgentTraceTaskPlanItem extends ValueObject
{
    /** @var int Items of one plan in the trace at most */
    public const int MAX_ITEMS = 60;

    /** @var int Characters of the title of an item in the trace */
    public const int TITLE_MAX_CHARS = 200;

    /** @var int Characters of the agent's instruction of an item in the trace */
    public const int INSTRUCTION_MAX_CHARS = 400;

    /** @var string The item and its subtree are not finished */
    public const string SHOWN_STATUS_OPEN = TaskPlanItem::STATUS_OPEN;

    /** @var string Finished: the item is done, or a container whose subtasks are all closed */
    public const string SHOWN_STATUS_DONE = TaskPlanItem::STATUS_DONE;

    /** @var string Blocked: its own status, the blocker of a closed container, or a blocked ancestor that covers it */
    public const string SHOWN_STATUS_BLOCKED = TaskPlanItem::STATUS_BLOCKED;

    /** @var string Does not apply: its own status, or an ancestor's that covers it */
    public const string SHOWN_STATUS_NOT_APPLICABLE = TaskPlanItem::STATUS_NOT_APPLICABLE;

    /** @var string|null The stable key of the item */
    public ?string $key = null;

    /** @var string The position of the item in the plan (`1`, `1.2`) */
    public string $numberPath = '';

    /** @var int How deep the item lies: 0 = a top-level item */
    public int $depth = 0;

    /** @var string The text of the item */
    public string $title = '';

    /** @var string The item's own state (`open`, `done`, `blocked`, `not_applicable`) */
    public string $status = '';

    /**
     * @var string The state the plan shows (`open`, `done`, `blocked`, `not_applicable`): a container derives it from
     *      its subtasks (closed when all are, blocked when its subtasks were blocked and none done), an item below a
     *      blocked or not applicable container takes that container's state
     */
    public string $shownStatus = self::SHOWN_STATUS_OPEN;

    /** @var string|null The one-line note of a terminal state: what was produced, why it is blocked, why it does not apply */
    public ?string $statusNote = null;

    /** @var bool Only the owner can lift the block (the item waits for the owner) */
    public bool $requiresUserAction = false;

    /** @var bool The block is transient: the item may be tried again */
    public bool $retryable = false;

    /** @var bool The item came from the purpose's seeded plan; false for an item the agent added */
    public bool $isSeeded = false;

    /** @var bool The seed found the item already satisfied and closed it at the start */
    public bool $isPreResolvedAtSeed = false;

    /** @var bool The platform closes the item from the record (a tool call, a widget, a delivered answer, a criterion), never the agent's tick */
    public bool $closesItself = false;

    /** @var bool The platform wrote the item's current terminal state */
    public bool $wasClosedByPlatform = false;

    /** @var string|null The machine done criterion of a seeded item (`keywords.curated`); null = the agent's tick decides */
    public ?string $doneCriterion = null;

    /** @var string|null The customer-facing progress step the item belongs to (a key of the purpose) */
    public ?string $customerProgressStepKey = null;

    /** @var string|null DEBUG: the agent's instruction of the item, when the title is its customer-facing name */
    public ?string $instruction = null;

    /** @var string[] DEBUG: the skills the item needs when it is the plan's next */
    public array $skillNames = [];

    /** @var AgentTraceTaskPlanItemDeclarations|null DEBUG: the seeded declarations of the item (gates and markers) that are set */
    public ?AgentTraceTaskPlanItemDeclarations $declarations = null;

    /** @var int|null DEBUG: the message index of the evidence the item was closed on */
    public ?int $evidenceMessageIndex = null;

    /** @var int|null DEBUG: the message index at which the platform closed the item */
    public ?int $platformResolvedAtMessageIndex = null;

    /**
     * @param TaskPlanItemAddress $taskPlanItemAddress an item of the plan with its position
     * @param string $title the text of the item, credentials shortened
     * @param bool $isDebug whether the DEBUG fields are filled
     * @return static
     */
    public static function fromItemAddress(TaskPlanItemAddress $taskPlanItemAddress, string $title, bool $isDebug = false): static
    {
        $taskPlanItem = $taskPlanItemAddress->item;
        $agentTraceTaskPlanItem = new static();
        $agentTraceTaskPlanItem->key = $taskPlanItemAddress->key !== '' ? $taskPlanItemAddress->key : null;
        $agentTraceTaskPlanItem->numberPath = $taskPlanItemAddress->numberPath;
        $agentTraceTaskPlanItem->depth = $taskPlanItemAddress->depth;
        $agentTraceTaskPlanItem->title = self::clip($title, self::TITLE_MAX_CHARS);
        $agentTraceTaskPlanItem->status = $taskPlanItem->status;
        $agentTraceTaskPlanItem->shownStatus = self::readShownStatus($taskPlanItemAddress);
        $statusNote = trim((string)($taskPlanItem->statusNote ?? ''));
        $agentTraceTaskPlanItem->statusNote = $statusNote !== '' ? RequestSnapshot::shortenSecretsInText($statusNote) : null;
        $agentTraceTaskPlanItem->requiresUserAction = $taskPlanItem->requiresUserAction;
        $agentTraceTaskPlanItem->retryable = $taskPlanItem->retryable;
        $agentTraceTaskPlanItem->isSeeded = $taskPlanItem->seededByPurpose;
        $agentTraceTaskPlanItem->isPreResolvedAtSeed = $taskPlanItem->preResolvedAtSeed;
        $agentTraceTaskPlanItem->closesItself = $taskPlanItem->isLeaf() && $taskPlanItem->carriesRecordEvidenceGate();
        $agentTraceTaskPlanItem->wasClosedByPlatform = $taskPlanItem->status !== TaskPlanItem::STATUS_OPEN
            && ($taskPlanItem->platformResolvedAtMessageIndex !== null || $taskPlanItem->preResolvedAtSeed);
        $agentTraceTaskPlanItem->doneCriterion = $taskPlanItem->doneCriterion;
        $agentTraceTaskPlanItem->customerProgressStepKey = $taskPlanItem->customerProgressStepKey;
        if (!$isDebug) {
            return $agentTraceTaskPlanItem;
        }
        $instruction = RequestSnapshot::shortenSecretsInText($taskPlanItem->text);
        $agentTraceTaskPlanItem->instruction = $instruction !== '' && $instruction !== $title ? self::clip($instruction, self::INSTRUCTION_MAX_CHARS) : null;
        $agentTraceTaskPlanItem->skillNames = array_values($taskPlanItem->skillNames);
        $agentTraceTaskPlanItem->declarations = AgentTraceTaskPlanItemDeclarations::fromTaskPlanItem($taskPlanItem);
        $agentTraceTaskPlanItem->evidenceMessageIndex = $taskPlanItem->evidenceMessageIndex;
        $agentTraceTaskPlanItem->platformResolvedAtMessageIndex = $taskPlanItem->platformResolvedAtMessageIndex;
        return $agentTraceTaskPlanItem;
    }

    /**
     * The state the plan shows for an item ({@see $shownStatus}): a blocked or not applicable ancestor covers an item
     * that is still open; a blocked item, or a closed container whose subtasks were blocked, shows blocked; an open
     * item (a container while any subtask is open) shows open; a closed one shows its own terminal state, done for a
     * container whose subtasks are all closed.
     */
    public static function readShownStatus(TaskPlanItemAddress $taskPlanItemAddress): string
    {
        $taskPlanItem = $taskPlanItemAddress->item;
        $coveringStatus = $taskPlanItemAddress->getStatusOfCoveringTerminalAncestor();
        if ($coveringStatus !== null && $taskPlanItem->status === TaskPlanItem::STATUS_OPEN) {
            return $coveringStatus;
        }
        if ($taskPlanItem->rendersAsBlockedOnPlanLine()) {
            return self::SHOWN_STATUS_BLOCKED;
        }
        if ($taskPlanItem->status === TaskPlanItem::STATUS_NOT_APPLICABLE) {
            return self::SHOWN_STATUS_NOT_APPLICABLE;
        }
        return $taskPlanItem->isOpen() ? self::SHOWN_STATUS_OPEN : self::SHOWN_STATUS_DONE;
    }

    protected static function clip(string $text, int $maxChars): string
    {
        return mb_strlen($text) > $maxChars ? mb_substr($text, 0, $maxChars - 1) . '…' : $text;
    }
}
