<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\EchoedToolCalls;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One tool call the model wrote as visible text beside its real calls ({@see AgentEchoedToolCallText}): the tool it
 * names and what the loop did with it — removed from the stored text (the same name and arguments as a real call of
 * the same response), or kept with a warning (no call of that name in the response, or the arguments differ). Nothing
 * of an echo is ever executed.
 *
 * @phpstan-consistent-constructor
 */
class AgentEchoedToolCall extends ValueObject
{
    /** @var string Removed: a real call of the same response has the same name and arguments */
    public const string OUTCOME_REMOVED = 'removed';

    /** @var string Kept, warned: no call of the response has this name (a call the model may believe it made) */
    public const string OUTCOME_KEPT_NOT_CALLED = 'keptNotCalled';

    /** @var string Kept, warned: a call of this name was made, with other arguments */
    public const string OUTCOME_KEPT_ARGUMENTS_DIFFER = 'keptArgumentsDiffer';

    /** @var string The tool the echo names (a `call_tool` echo: the tool it wraps) */
    public string $toolName = '';

    /** @var string One of the OUTCOME_* constants */
    public string $outcome = self::OUTCOME_REMOVED;

    /** @var int Characters taken out of the text for this echo (0 when kept) */
    public int $removedCharacterCount = 0;

    /** @var bool The echo stood in a fenced block, which went with it */
    public bool $removedWithFence = false;

    /** @var bool The model's commentary attached to the echo (the rest of its paragraph) went with it */
    public bool $removedWithCommentary = false;

    public static function create(string $toolName, string $outcome): static
    {
        $agentEchoedToolCall = new static();
        $agentEchoedToolCall->toolName = $toolName;
        $agentEchoedToolCall->outcome = $outcome;
        return $agentEchoedToolCall;
    }

    public function isRemoved(): bool
    {
        return $this->outcome === self::OUTCOME_REMOVED;
    }

    /** Two echoes of the same call are two echoes, in the order of the text. */
    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)spl_object_id($this));
    }

    /** @return array<string, bool|int|string> the stored form in the turn event's payload */
    public function toTurnEventArray(): array
    {
        return [
            'toolName' => $this->toolName,
            'outcome' => $this->outcome,
            'removedCharacterCount' => $this->removedCharacterCount,
            'removedWithFence' => $this->removedWithFence,
            'removedWithCommentary' => $this->removedWithCommentary,
        ];
    }
}
