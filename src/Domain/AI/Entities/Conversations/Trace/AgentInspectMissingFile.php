<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A file a call looked for and did not store ("Logo · not saved"): an issue of the call's outcome, never a file row.
 * One per target, subject and reason ({@see uniqueKey()}): a later call that reports the same download again (a status
 * check of a running job carries the job's issues) names no second missing file; the first call that missed it keeps
 * its round and step.
 *
 * @phpstan-consistent-constructor
 */
class AgentInspectMissingFile extends ValueObject
{
    public ?int $turnNumber = null;

    public ?string $stepId = null;

    public ?string $toolName = null;

    public ?string $subjectKey = null;

    public ?string $subjectLabel = null;

    public string $reasonCode = '';

    /** @var string|null The call's target in words (`example.com`) */
    public ?string $targetLabel = null;

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic(implode('|', [$this->targetLabel ?? '', $this->subjectKey ?? $this->subjectLabel ?? '', $this->reasonCode]));
    }
}
