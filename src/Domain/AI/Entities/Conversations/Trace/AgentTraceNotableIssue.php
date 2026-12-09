<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Validation\Constraints\Choice;

/**
 * One notable issue of a round ("Auffällig"), derived by fixed rules from the steps and never stored or written by a
 * model ({@see \DDD\Domain\AI\Services\Conversations\Trace\AgentTraceNotableIssuesService}): attempts of one goal without
 * a success, a call over its detach window, files the drive has not released, a failed step. The conversation head
 * shows the union of the rounds' issues, each with its round and a jump to its step.
 *
 * @phpstan-consistent-constructor
 */
class AgentTraceNotableIssue extends ValueObject
{
    /** Calls with the same attempt key, none of them DONE ("Logo: 3 Versuche, nicht gefunden") */
    public const string KIND_ATTEMPTS_WITHOUT_SUCCESS = 'ATTEMPTS_WITHOUT_SUCCESS';

    /** A call held the turn longer than the detach window */
    public const string KIND_OVER_DETACH_WINDOW = 'OVER_DETACH_WINDOW';

    /** Files of the round wait for the malware scan or were blocked or quarantined */
    public const string KIND_FILES_NOT_RELEASED = 'FILES_NOT_RELEASED';

    /** A step failed (the call failed, or its outcome says FAILED) */
    public const string KIND_STEP_FAILED = 'STEP_FAILED';

    /** @var string[] */
    public const array KINDS = [self::KIND_ATTEMPTS_WITHOUT_SUCCESS, self::KIND_OVER_DETACH_WINDOW, self::KIND_FILES_NOT_RELEASED, self::KIND_STEP_FAILED];

    #[Choice(choices: self::KINDS)]
    public string $kind = self::KIND_STEP_FAILED;

    /** @var int|null The round (turn number) the issue belongs to */
    public ?int $turnNumber = null;

    /** @var string|null The step to jump to: the first one of an attempt group, the call itself otherwise */
    public ?string $stepId = null;

    public ?string $toolName = null;

    /** @var string|null The attempt key of an attempt group */
    public ?string $attemptKey = null;

    /** @var string|null The subject key of the first issue of the group's last call (`logo`) */
    public ?string $subjectKey = null;

    /** @var string|null The subject in words when it has no key, or the call's target */
    public ?string $subjectLabel = null;

    /** @var string|null The reason code of the last attempt or of the failed outcome (`NOT_FOUND`) */
    public ?string $reasonCode = null;

    /** @var int How many: attempts, files, the foreground seconds of a call over its window */
    public int $count = 0;

    /** @var int|null The window in milliseconds of {@see KIND_OVER_DETACH_WINDOW} */
    public ?int $limitMs = null;

    /** @var int|null The foreground milliseconds of {@see KIND_OVER_DETACH_WINDOW} */
    public ?int $valueMs = null;

    public static function of(string $kind, ?int $turnNumber, ?string $stepId): static
    {
        $agentTraceNotableIssue = new static();
        $agentTraceNotableIssue->kind = $kind;
        $agentTraceNotableIssue->turnNumber = $turnNumber;
        $agentTraceNotableIssue->stepId = $stepId;
        return $agentTraceNotableIssue;
    }
}
