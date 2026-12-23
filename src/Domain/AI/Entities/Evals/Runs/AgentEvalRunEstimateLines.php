<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals\Runs;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The lines of a run's cost estimate ({@see AgentEvalRunEstimateLine}), one per part and model, in the order added.
 *
 * @property AgentEvalRunEstimateLine[] $elements
 * @method AgentEvalRunEstimateLine[] getElements()
 * @method AgentEvalRunEstimateLine|null first()
 * @method AgentEvalRunEstimateLine|null getByUniqueKey(string $uniqueKey)
 * @phpstan-consistent-constructor
 */
class AgentEvalRunEstimateLines extends ObjectSet
{
    /** The line of a part and model; a new empty line (added) when there is none yet. */
    public function findOrAddLine(string $part, ?string $modelName = null): AgentEvalRunEstimateLine
    {
        $agentEvalRunEstimateLine = AgentEvalRunEstimateLine::forPart($part, $modelName);
        $existingLine = $this->getByUniqueKey($agentEvalRunEstimateLine->uniqueKey());
        if ($existingLine instanceof AgentEvalRunEstimateLine) {
            return $existingLine;
        }
        $addedLine = $agentEvalRunEstimateLine;
        $this->add($addedLine);
        return $agentEvalRunEstimateLine;
    }

    /** The lines' cost summed, in USD. */
    public function sumCostInUSD(): float
    {
        $costInUSD = 0.0;
        foreach ($this->getElements() as $agentEvalRunEstimateLine) {
            $costInUSD += $agentEvalRunEstimateLine->costInUSD;
        }
        return round($costInUSD, 6);
    }

    /** The line of a part and model; null when there is none. */
    public function findLine(string $part, ?string $modelName = null): ?AgentEvalRunEstimateLine
    {
        $agentEvalRunEstimateLine = $this->getByUniqueKey(AgentEvalRunEstimateLine::forPart($part, $modelName)->uniqueKey());
        return $agentEvalRunEstimateLine instanceof AgentEvalRunEstimateLine ? $agentEvalRunEstimateLine : null;
    }

    /** Removes the lines without cost and without case runs. */
    public function removeEmptyLines(): void
    {
        foreach ($this->getElements() as $agentEvalRunEstimateLine) {
            if ($agentEvalRunEstimateLine->caseRuns === 0 && $agentEvalRunEstimateLine->costInUSD <= 0.0) {
                $this->remove($agentEvalRunEstimateLine);
            }
        }
    }
}
