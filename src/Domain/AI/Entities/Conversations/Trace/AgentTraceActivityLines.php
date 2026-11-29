<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The narrated lines of a turn, one per tool-call message.
 *
 * @property AgentTraceActivityLine[] $elements
 * @method AgentTraceActivityLine[] getElements()
 * @method AgentTraceActivityLine|null first()
 * @method AgentTraceActivityLine|null getByUniqueKey(string $uniqueKey)
 */
class AgentTraceActivityLines extends ObjectSet
{
    /**
     * Keeps a line: the line of an ended state wins over the line of a running one, a newer line over an older one
     * of the same rank.
     *
     * @param AgentTraceActivityLine $agentTraceActivityLine
     * @return void
     */
    public function keepLine(AgentTraceActivityLine $agentTraceActivityLine): void
    {
        $keptLine = $this->findOfMessageId($agentTraceActivityLine->toolCallMessageId);
        if ($keptLine === null) {
            $this->add($agentTraceActivityLine);
            return;
        }
        if ($keptLine->isEndedState() && !$agentTraceActivityLine->isEndedState()) {
            return;
        }
        $this->replace($agentTraceActivityLine);
    }

    /**
     * @param int $toolCallMessageId
     * @return AgentTraceActivityLine|null The line of a tool-call message, or null
     */
    public function findOfMessageId(int $toolCallMessageId): ?AgentTraceActivityLine
    {
        return $this->getByUniqueKey(AgentTraceActivityLine::buildUniqueKeyOfMessageId($toolCallMessageId));
    }
}
