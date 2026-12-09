<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The calls of one round that pursued the same goal: they share an attempt key reported by their tools, across tools
 *. The round summary names the group ("Logo · 3 Versuche"), each step carries its
 * position ({@see AgentTraceStep::$attemptNumber}).
 *
 * @phpstan-consistent-constructor
 */
class AgentTraceAttemptGroup extends ValueObject
{
    public string $attemptKey = '';

    public int $attemptCount = 0;

    /** @var bool Whether one of the attempts reached DONE */
    public bool $hasDone = false;

    /** @var string[] The step ids of the attempts, in order */
    public array $stepIds = [];

    /** @var string|null The first issue's subject key of the last attempt (`logo`) */
    public ?string $subjectKey = null;

    /** @var string|null The target or subject in words */
    public ?string $subjectLabel = null;

    /** @var string|null The reason code of the last attempt that had one */
    public ?string $lastReasonCode = null;
}
