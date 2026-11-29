<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Messages\LoadedCapabilities;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * One turn built as a trace, with the loaded sets the next turn starts from: the set of the turn's newest model call
 * and the set of its newest row. Never serialised.
 */
class AgentTraceTurnBuild extends ValueObject
{
    /** @var AgentTurnTrace The turn as a trace */
    public AgentTurnTrace $agentTurnTrace;

    /** @var LoadedCapabilities|null The loaded set of the newest model call so far; null = none yet */
    public ?LoadedCapabilities $previousLoadedCapabilities = null;

    /** @var LoadedCapabilities|null The loaded set of the newest row so far; null = unknown */
    public ?LoadedCapabilities $runningLoadedCapabilities = null;

    /**
     * @param AgentTurnTrace $agentTurnTrace
     * @param LoadedCapabilities|null $previousLoadedCapabilities
     * @param LoadedCapabilities|null $runningLoadedCapabilities
     * @return static
     */
    public static function of(AgentTurnTrace $agentTurnTrace, ?LoadedCapabilities $previousLoadedCapabilities, ?LoadedCapabilities $runningLoadedCapabilities): static
    {
        $agentTraceTurnBuild = new static();
        $agentTraceTurnBuild->agentTurnTrace = $agentTurnTrace;
        $agentTraceTurnBuild->previousLoadedCapabilities = $previousLoadedCapabilities;
        $agentTraceTurnBuild->runningLoadedCapabilities = $runningLoadedCapabilities;
        return $agentTraceTurnBuild;
    }
}
