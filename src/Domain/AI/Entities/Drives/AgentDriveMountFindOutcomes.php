<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The outcomes of the mounts of one `findFiles` call, in the order of the mounts ({@see AgentDriveMountFindOutcome})
 *
 * @property AgentDriveMountFindOutcome[] $elements
 * @method AgentDriveMountFindOutcome[] getElements()
 */
class AgentDriveMountFindOutcomes extends ObjectSet
{
    /**
     * @var string|null The stages of the search over these mounts, `stage;dur=<ms>` joined by `, ` in the order they ran
     *     (`prepare`, `send`, `inProcess`, `wait`, `answers`, `complete`; one mount alone: `inProcess`): together with the
     *     merge they make the call's `search` ({@see \DDD\Domain\AI\Entities\Drives\AgentDriveFindAnswer::$searchTimings})
     */
    public ?string $stageTimings = null;

    /** Adds a stage: its milliseconds since `$startedAtHr` (an `hrtime(true)` value); answers the `hrtime(true)` of now */
    public function addStageTiming(string $stageName, int $startedAtHr): int
    {
        $nowHr = hrtime(true);
        $stageTiming = $stageName . ';dur=' . max(0, (int)round(($nowHr - $startedAtHr) / 1_000_000));
        $this->stageTimings = $this->stageTimings !== null && $this->stageTimings !== '' ? $this->stageTimings . ', ' . $stageTiming : $stageTiming;
        return $nowHr;
    }

    /** The mounts this call asks (those an earlier answer did not finish) */
    public function countAsked(): int
    {
        $askedCount = 0;
        foreach ($this->getElements() as $agentDriveMountFindOutcome) {
            if (!$agentDriveMountFindOutcome->isDone) {
                $askedCount++;
            }
        }
        return $askedCount;
    }
}
