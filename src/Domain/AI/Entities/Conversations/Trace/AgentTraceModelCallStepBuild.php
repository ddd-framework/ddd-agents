<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Messages\LoadedCapabilities;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The step of a model call, with the loaded set the next model call is compared with (the call's own set, or the one
 * before when the call names none). Never serialised.
 */
class AgentTraceModelCallStepBuild extends ValueObject
{
    /** @var AgentTraceStep The step of the model call */
    public AgentTraceStep $agentTraceStep;

    /** @var LoadedCapabilities|null The loaded set of the newest model call so far; null = none yet */
    public ?LoadedCapabilities $previousLoadedCapabilities = null;

    /**
     * @param AgentTraceStep $agentTraceStep
     * @param LoadedCapabilities|null $previousLoadedCapabilities
     * @return static
     */
    public static function of(AgentTraceStep $agentTraceStep, ?LoadedCapabilities $previousLoadedCapabilities): static
    {
        $agentTraceModelCallStepBuild = new static();
        $agentTraceModelCallStepBuild->agentTraceStep = $agentTraceStep;
        $agentTraceModelCallStepBuild->previousLoadedCapabilities = $previousLoadedCapabilities;
        return $agentTraceModelCallStepBuild;
    }
}
