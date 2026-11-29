<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Quality;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The quality figures of a period at a glance: where the agent failed, how many purposed runs finished, how the
 * newest evaluation run ended, and the same counted figures of the period before for comparison.
 *
 * @phpstan-consistent-constructor
 */
class AgentQualitySummary extends ValueObject
{
    /** @var AgentQualityPeriodFigures The counted figures of the period */
    public AgentQualityPeriodFigures $figures;

    /** @var AgentQualityPeriodFigures|null The same figures of the period of equal length before it */
    public ?AgentQualityPeriodFigures $previousFigures = null;

    /** @var int|null Conversations that are marked as running although their last heartbeat is older than the limit, now */
    public ?int $stuckRunCount = null;

    /** @var int The seconds without a heartbeat after which a running conversation counts as stuck */
    public int $stuckAfterSeconds = 0;

    /** @var int|null Purposed runs started in the period (root conversations with a purpose) */
    public ?int $purposeRunCount = null;

    /** @var int|null Of those, the runs that are closed as completed */
    public ?int $finishedPurposeRunCount = null;

    /** @var float|null The share of the purposed runs that finished, 0–1; null without a run */
    public ?float $purposeFinishRate = null;

    /** @var AgentQualityEvalRunSummary|null The newest recorded evaluation run; null when none is recorded or the records cannot be read */
    public ?AgentQualityEvalRunSummary $latestEvalRun = null;

    /** @var bool False: the package stores no rating of an answer, so there is no count of negative ratings */
    public bool $isSatisfactionCaptured = false;

    /** @var int|null Answers rated negatively in the period; null while no rating is captured */
    public ?int $thumbsDownCount = null;

    /** @var string[] The parts that could not be read (the name of each read); empty = everything was read */
    public array $unavailableParts = [];

    /**
     * Sets the purpose figures from the runs and finished runs of every purpose.
     *
     * @param int $purposeRunCount
     * @param int $finishedPurposeRunCount
     * @return void
     */
    public function applyPurposeRunCounts(int $purposeRunCount, int $finishedPurposeRunCount): void
    {
        $this->purposeRunCount = max(0, $purposeRunCount);
        $this->finishedPurposeRunCount = max(0, min($finishedPurposeRunCount, $this->purposeRunCount));
        $this->purposeFinishRate = $this->purposeRunCount > 0 ? round($this->finishedPurposeRunCount / $this->purposeRunCount, 4) : null;
    }
}
