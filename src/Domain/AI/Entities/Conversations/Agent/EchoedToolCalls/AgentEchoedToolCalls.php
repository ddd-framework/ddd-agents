<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\EchoedToolCalls;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The tool calls a model response wrote as text, in the order of the text ({@see AgentEchoedToolCall}).
 *
 * @property AgentEchoedToolCall[] $elements
 * @method AgentEchoedToolCall[] getElements()
 * @phpstan-consistent-constructor
 */
class AgentEchoedToolCalls extends ObjectSet
{
    public function hasRemovedEchoes(): bool
    {
        foreach ($this->getElements() as $agentEchoedToolCall) {
            if ($agentEchoedToolCall->isRemoved()) {
                return true;
            }
        }
        return false;
    }

    /** An echo stayed in the text: no call of its name, or other arguments — the trace warns. */
    public function hasKeptEchoes(): bool
    {
        foreach ($this->getElements() as $agentEchoedToolCall) {
            if (!$agentEchoedToolCall->isRemoved()) {
                return true;
            }
        }
        return false;
    }

    /** @return string[] the tool names of the echoes, in the order of the text */
    public function getToolNames(): array
    {
        $toolNames = [];
        foreach ($this->getElements() as $agentEchoedToolCall) {
            $toolNames[] = $agentEchoedToolCall->toolName;
        }
        return $toolNames;
    }

    /** @return array<int, array<string, bool|int|string>> the stored list in the turn event's payload */
    public function toTurnEventList(): array
    {
        $turnEventList = [];
        foreach ($this->getElements() as $agentEchoedToolCall) {
            $turnEventList[] = $agentEchoedToolCall->toTurnEventArray();
        }
        return $turnEventList;
    }
}
