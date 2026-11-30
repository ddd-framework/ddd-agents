<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One seeded declaration of a task plan item as the trace shows it at the debug level: the field, its value kind
 * ({@see \DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanItemDeclaration::FIELD_KINDS}) and its value as text.
 */
class AgentTraceTaskPlanItemDeclaration extends ValueObject
{
    /** @var int Characters of a value in the trace */
    public const int VALUE_MAX_CHARS = 300;

    /** @var string The declaration field (`doneRequiresToolCall`, `closedQuestionOptions`, …) */
    public string $name = '';

    /** @var string The value kind (`text`, `nonEmptyArray`, `nameList`, `bool`, `connectedChannel`, `closedQuestionOptions`, `reasoningEffort`) */
    public string $kind = '';

    /** @var string The value as text: a list joined by commas, an array as JSON, a flag as `true` */
    public string $value = '';

    public static function of(string $name, string $kind, string $value): static
    {
        $agentTraceTaskPlanItemDeclaration = new static();
        $agentTraceTaskPlanItemDeclaration->name = $name;
        $agentTraceTaskPlanItemDeclaration->kind = $kind;
        $agentTraceTaskPlanItemDeclaration->value = mb_strlen($value) > self::VALUE_MAX_CHARS ? mb_substr($value, 0, self::VALUE_MAX_CHARS - 1) . '…' : $value;
        return $agentTraceTaskPlanItemDeclaration;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->name);
    }
}
