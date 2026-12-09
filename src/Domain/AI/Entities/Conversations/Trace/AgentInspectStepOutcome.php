<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcome;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The outcome of the step a group of the workspace tab belongs to (its head names the outcome sentence), without the
 * file references: the files are the rows of the page.
 *
 * @phpstan-consistent-constructor
 */
class AgentInspectStepOutcome extends ValueObject
{
    public string $stepId = '';

    public ?string $toolName = null;

    public ?ToolCallOutcome $outcome = null;

    public static function of(string $stepId, ?string $toolName, ToolCallOutcome $toolCallOutcome): static
    {
        $agentInspectStepOutcome = new static();
        $agentInspectStepOutcome->stepId = $stepId;
        $agentInspectStepOutcome->toolName = $toolName;
        $outcomeWithoutFiles = clone $toolCallOutcome;
        $outcomeWithoutFiles->fileReferences = null;
        $agentInspectStepOutcome->outcome = $outcomeWithoutFiles;
        return $agentInspectStepOutcome;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->stepId);
    }
}
