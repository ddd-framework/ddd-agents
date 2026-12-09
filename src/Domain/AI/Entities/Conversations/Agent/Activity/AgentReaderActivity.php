<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Activity;

use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * What a reader who only looks sees of a running turn (an admin's inspection, the transcript of a chat connection):
 * the turn's step lines as the owner's chat builds them, without a narrator call
 * ({@see \DDD\Domain\AI\Services\Conversations\AgentActivityLinesService::findLinesForTurnWithoutNarrating()}), whether
 * the turn still runs and the background jobs of the conversation whose end is not reported yet.
 */
class AgentReaderActivity extends ValueObject
{
    /** @var int|null The message that started the turn the lines follow */
    public ?int $turnMessageId = null;

    /** @var bool Whether the turn still runs */
    public bool $turnRunning = false;

    /** @var AgentActivityLines The step lines of the turn in row order */
    public AgentActivityLines $elements;

    /** @var AgentBackgroundJobs The background jobs of the conversation's tree whose end is not reported yet, oldest first */
    public AgentBackgroundJobs $runningBackgroundJobs;

    /**
     * @var AgentReaderLivePhases|null What the running calls of the turn do now: the phase each reported with its budget
     *      (the live strip of the conversation view); null when no call reported one
     */
    public ?AgentReaderLivePhases $livePhases = null;

    /** @var DateTime|null When the read turn started (the strip's elapsed time) */
    public ?DateTime $turnStartedAt = null;

    /** @var int The tool calls of the read turn so far (the strip's "Schritt n") */
    public int $stepCount = 0;

    /** @var int|null The files of the read turn the drive has not released yet for the reader (the wait for the scan) */
    public ?int $pendingScanFileCount = null;

    /** @var int|null The items of the task plan, when the conversation has one */
    public ?int $taskPlanItemCount = null;

    /** @var int|null The done items of the task plan */
    public ?int $taskPlanDoneItemCount = null;

    /** @var string|null The title of the plan item in progress */
    public ?string $taskPlanCurrentItemTitle = null;
}
