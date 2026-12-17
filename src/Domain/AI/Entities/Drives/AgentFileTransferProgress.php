<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * Where a background copy stands, per target: what the owner reads on the job's line in the chat and the agent in
 * `check_delegations` while it runs ({@see buildProgressNote()}: `12 of 45 files done (10 copied, 1 refused, 1 failed)
 * · a/Plans 9/9 · b/Reports 3/36 · last problem: …`).
 *
 * @property AgentFileTransferTargetProgress[] $elements
 * @method AgentFileTransferTargetProgress|null getByUniqueKey(string $uniqueKey)
 * @method AgentFileTransferTargetProgress[] getElements()
 */
class AgentFileTransferProgress extends ObjectSet
{
    /** @var int Characters of the last problem the note keeps */
    public const int LAST_PROBLEM_MAX_CHARACTERS = 80;

    /** @var string|null The last refusal or failure, as one short line */
    public ?string $lastProblem = null;

    /** The progress of one target, added with `$plannedCount` when it is new */
    public function requireTarget(int $targetIndex, string $targetLabel = '', int $plannedCount = 0): AgentFileTransferTargetProgress
    {
        $agentFileTransferTargetProgress = $this->getByUniqueKey(AgentFileTransferTargetProgress::uniqueKeyStatic((string)$targetIndex));
        if ($agentFileTransferTargetProgress === null) {
            $agentFileTransferTargetProgress = new AgentFileTransferTargetProgress();
            $agentFileTransferTargetProgress->targetIndex = $targetIndex;
            $agentFileTransferTargetProgress->targetLabel = $targetLabel;
            $agentFileTransferTargetProgress->plannedCount = $plannedCount;
            $this->add($agentFileTransferTargetProgress);
        }
        return $agentFileTransferTargetProgress;
    }

    /** Counts what one slice did into its target */
    public function addSliceOutcome(AgentFileTransferSlice $agentFileTransferSlice): void
    {
        $agentFileTransferTargetProgress = $this->requireTarget($agentFileTransferSlice->targetIndex);
        if ($agentFileTransferSlice->saveResult !== null) {
            $agentFileTransferTargetProgress->copiedCount += $agentFileTransferSlice->saveResult->savedFiles?->count() ?? 0;
            $refusedCount = count($agentFileTransferSlice->saveResult->refusedLines);
            $agentFileTransferTargetProgress->refusedCount += $refusedCount;
            if ($refusedCount > 0) {
                $this->lastProblem = (string)end($agentFileTransferSlice->saveResult->refusedLines);
            }
            return;
        }
        $agentFileTransferTargetProgress->failedCount += $agentFileTransferSlice->countSourceFiles();
        if ($agentFileTransferSlice->failureReason !== null) {
            $this->lastProblem = $agentFileTransferSlice->failureReason;
        }
    }

    public function countPlanned(): int
    {
        $plannedCount = 0;
        foreach ($this->getElements() as $agentFileTransferTargetProgress) {
            $plannedCount += $agentFileTransferTargetProgress->plannedCount;
        }
        return $plannedCount;
    }

    public function countDone(): int
    {
        $doneCount = 0;
        foreach ($this->getElements() as $agentFileTransferTargetProgress) {
            $doneCount += $agentFileTransferTargetProgress->countDone();
        }
        return $doneCount;
    }

    /** The one line of the job: totals first (they survive the cut of the live note), then each target, the last problem */
    public function buildProgressNote(): string
    {
        $copiedCount = 0;
        $refusedCount = 0;
        $failedCount = 0;
        $targetParts = [];
        foreach ($this->getElements() as $agentFileTransferTargetProgress) {
            $copiedCount += $agentFileTransferTargetProgress->copiedCount;
            $refusedCount += $agentFileTransferTargetProgress->refusedCount;
            $failedCount += $agentFileTransferTargetProgress->failedCount;
            // the last two levels name a target among several (`customer-a/Plans`, `customer-b/Plans`)
            $shortTargetLabel = implode('/', array_slice(explode('/', trim($agentFileTransferTargetProgress->targetLabel, '/')), -2));
            $targetParts[] = sprintf('%s %d/%d', $shortTargetLabel !== '' ? $shortTargetLabel : '#' . ($agentFileTransferTargetProgress->targetIndex + 1), $agentFileTransferTargetProgress->countDone(), $agentFileTransferTargetProgress->plannedCount);
        }
        $progressNote = sprintf('%d of %d files done (%d copied, %d refused, %d failed)', $this->countDone(), $this->countPlanned(), $copiedCount, $refusedCount, $failedCount);
        if (count($targetParts) > 1) {
            $progressNote .= ' · ' . implode(' · ', $targetParts);
        }
        if ($this->lastProblem !== null && trim($this->lastProblem) !== '') {
            $progressNote .= ' · last problem: ' . mb_substr(trim($this->lastProblem), 0, static::LAST_PROBLEM_MAX_CHARACTERS);
        }
        return $progressNote;
    }
}
