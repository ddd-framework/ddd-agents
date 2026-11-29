<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The outcome of running a stored read-only tool call once more: what the tool answers now, beside what it answered
 * then. Nothing of it is stored.
 */
class AgentToolCallReplay extends ValueObject
{
    /** @var int|null The stored tool-call message that was run again */
    public ?int $messageId = null;

    /** @var string|null The tool */
    public ?string $toolName = null;

    /** @var string|null The arguments the tool was run with (those of the stored call), as JSON */
    public ?string $argumentsJson = null;

    /** @var string The answer of the tool now, at most {@see AgentTraceStep::RESULT_MAX_CHARS} characters */
    public string $result = '';

    /** @var int Characters of the whole answer */
    public int $resultChars = 0;

    /** @var bool Whether {@see $result} was cut */
    public bool $isResultCut = false;

    /** @var bool Whether the tool answered with an error or the call was refused before it ran */
    public bool $isError = false;

    /** @var int|null How long the tool ran */
    public ?int $durationMs = null;

    /** @var bool Whether the answer now equals the stored answer of the call */
    public bool $isSameAsStoredResult = false;
}
