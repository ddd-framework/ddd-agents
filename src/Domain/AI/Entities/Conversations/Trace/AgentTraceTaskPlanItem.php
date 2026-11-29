<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanItemAddress;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * One item of the task plan after a TASK_PLAN step: where it stands in the plan, its title and its state.
 */
class AgentTraceTaskPlanItem extends ValueObject
{
    /** @var int Items of one plan in the trace at most */
    public const int MAX_ITEMS = 60;

    /** @var int Characters of the title of an item in the trace */
    public const int TITLE_MAX_CHARS = 200;

    /** @var string|null The stable key of the item */
    public ?string $key = null;

    /** @var string The position of the item in the plan (`1`, `1.2`) */
    public string $numberPath = '';

    /** @var int How deep the item lies: 0 = a top-level item */
    public int $depth = 0;

    /** @var string The text of the item */
    public string $title = '';

    /** @var string The state of the item (`open`, `done`, `blocked`, `not_applicable`) */
    public string $status = '';

    /**
     * @param TaskPlanItemAddress $taskPlanItemAddress an item of the plan with its position
     * @param string $title the text of the item, credentials shortened
     * @return static
     */
    public static function fromItemAddress(TaskPlanItemAddress $taskPlanItemAddress, string $title): static
    {
        $agentTraceTaskPlanItem = new static();
        $agentTraceTaskPlanItem->key = $taskPlanItemAddress->key !== '' ? $taskPlanItemAddress->key : null;
        $agentTraceTaskPlanItem->numberPath = $taskPlanItemAddress->numberPath;
        $agentTraceTaskPlanItem->depth = $taskPlanItemAddress->depth;
        $agentTraceTaskPlanItem->title = mb_strlen($title) > self::TITLE_MAX_CHARS ? mb_substr($title, 0, self::TITLE_MAX_CHARS - 1) . '…' : $title;
        $agentTraceTaskPlanItem->status = $taskPlanItemAddress->item->status;
        return $agentTraceTaskPlanItem;
    }
}
