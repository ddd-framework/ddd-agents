<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanItem;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * One line of the rejection block a refused plan call returned to the agent ({@see \DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanUpdateRejections}),
 * as the trace shows it at the debug level, with the item key the line names first.
 */
class AgentTraceTaskPlanRejection extends ValueObject
{
    /** @var string The rejection line, as the agent read it */
    public string $line = '';

    /** @var string|null The first item key the line names in quotes (`"2.1"`); null when it names none */
    public ?string $itemKey = null;

    public static function ofLine(string $line): static
    {
        $agentTraceTaskPlanRejection = new static();
        $agentTraceTaskPlanRejection->line = $line;
        $keyPattern = substr(TaskPlanItem::KEY_PATTERN, 1, -1);
        $agentTraceTaskPlanRejection->itemKey = preg_match('/"(' . $keyPattern . ')"/', $line, $matches) === 1 ? $matches[1] : null;
        return $agentTraceTaskPlanRejection;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->line);
    }
}
