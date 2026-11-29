<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceOptions;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceStep;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * A package that owns a tool adds what only it knows to the trace step of a call of that tool: the terminal block of a
 * shell command, the mark of a file edit. The trace service calls every registered enricher for every tool-call step
 * ({@see AgentTraceStep::KIND_TOOL_CALL}) with the step and the stored message; an enricher leaves a step of a tool
 * it does not own untouched.
 *
 * An enricher reads the stored call only (its arguments, its result) and makes no query: it runs once per step. What
 * it writes at the STEPS level must be free of arguments, results and output; those belong to the DEBUG level
 * ({@see AgentTraceOptions::isDebug()}) and pass the secret shortener
 * ({@see \DDD\Domain\AI\Entities\Conversations\Messages\RequestSnapshot::shortenSecretsInText()}).
 *
 * Register an implementation as a service; the tag is added by this interface.
 */
#[AutoconfigureTag(AgentTraceStepEnricher::TAG)]
interface AgentTraceStepEnricher
{
    /** @var string The service tag of the enrichers */
    public const string TAG = 'ai.agent_trace_step_enricher';

    /**
     * Adds to the step what the enricher knows about the call.
     *
     * @param AgentTraceStep $agentTraceStep the step built from the message (the real tool name is in `toolName`)
     * @param AIConversationMessage $toolCallMessage the stored tool-call message
     * @param AgentTraceOptions $agentTraceOptions the level of the trace
     * @return void
     */
    public function enrichTraceStep(AgentTraceStep $agentTraceStep, AIConversationMessage $toolCallMessage, AgentTraceOptions $agentTraceOptions): void;
}
