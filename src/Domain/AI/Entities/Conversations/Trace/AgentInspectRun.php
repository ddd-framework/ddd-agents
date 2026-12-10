<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcome;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Validation\Constraints\Choice;

/**
 * One run of a background-job tool in the tab "Hintergrund-Jobs": a detached call with its job, or a call that ended inside the detach window ("lief im Schritt", no job
 * number). Its sentence comes from the outcome of the call that started it; the job's label stays the model's text.
 *
 * @phpstan-consistent-constructor
 */
class AgentInspectRun extends ValueObject
{
    /** The call detached: a background job ran the rest */
    public const string KIND_JOB = 'JOB';

    /** The call ended inside its step: no job */
    public const string KIND_IN_STEP = 'IN_STEP';

    #[Choice(choices: [self::KIND_JOB, self::KIND_IN_STEP])]
    public string $kind = self::KIND_IN_STEP;

    public ?int $turnNumber = null;

    public ?string $stepId = null;

    public ?int $toolCallMessageId = null;

    public ?string $toolName = null;

    /** @var string|null For a job: one of {@see AgentBackgroundJob}::STATE_*; for a run in the step the call's status */
    public ?string $state = null;

    public ?DateTime $startedAt = null;

    public ?DateTime $endedAt = null;

    public ?int $durationMs = null;

    /** @var int|null The milliseconds the call held the turn */
    public ?int $foregroundMs = null;

    public ?int $detachWindowMs = null;

    public ?ToolCallOutcome $outcome = null;

    /** @var int The files the run stored (its file changes, else its outcome's files) */
    public int $fileCount = 0;

    /** @var AgentBackgroundJob|null The job (only for {@see KIND_JOB}) */
    public ?AgentBackgroundJob $backgroundJob = null;

    /**
     * @var bool Whether the run counts: in the round's chip, in the tab's counter and with a line at its step. A short
     * run that never detached and carries no file and no notice is listed, but not counted ({@see countsAsRun()}).
     */
    public bool $isCounted = true;

    /**
     * The rule of the counted runs, one place for the tab, the round summary and the steps: a run counts when it
     * detached into a job, stored files, carries a notice of its outcome, failed, or held the turn longer than the
     * detach window. A short read that ended in its step without any of these is listed only.
     */
    public static function countsAsRun(bool $detached, int $fileCount, ?ToolCallOutcome $toolCallOutcome, bool $failed, bool $exceedsDetachWindow): bool
    {
        return $detached || $fileCount > 0 || $failed || $exceedsDetachWindow || ($toolCallOutcome?->carriesNotice() ?? false);
    }
}
