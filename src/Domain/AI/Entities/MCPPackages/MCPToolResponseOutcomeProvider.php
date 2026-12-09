<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\MCPPackages;

use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcome;

/**
 * A tool response that reports what the call did as typed facts for a reader
 * ({@see ToolCallOutcome}). The outcome rides beside the result, never
 * in it: the model reads the same text as before, the loop stores the outcome on the call
 * ({@see \DDD\Domain\AI\Entities\Conversations\Messages\ToolCall::$outcome}) and the trace shows it. A tool whose result
 * is no such DTO reports through its call context instead
 * ({@see \DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance::reportOutcome()}).
 */
interface MCPToolResponseOutcomeProvider
{
    /** The outcome of this result, or null when the tool reports none for it. */
    public function buildToolCallOutcome(): ?ToolCallOutcome;
}
