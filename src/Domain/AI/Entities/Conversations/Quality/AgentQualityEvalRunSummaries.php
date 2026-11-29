<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Quality;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * Recorded evaluation runs as the quality view lists them ({@see AgentQualityEvalRunSummary}), the newest first.
 *
 * @property AgentQualityEvalRunSummary[] $elements
 * @method AgentQualityEvalRunSummary[] getElements()
 * @method AgentQualityEvalRunSummary|null first()
 * @method AgentQualityEvalRunSummary|null getByUniqueKey(string $uniqueKey)
 */
class AgentQualityEvalRunSummaries extends ObjectSet
{
    /**
     * The ids of the runs that have one.
     *
     * @return int[]
     */
    public function getEvalRunIds(): array
    {
        $evalRunIds = [];
        foreach ($this->getElements() as $agentQualityEvalRunSummary) {
            if ($agentQualityEvalRunSummary->evalRunId !== null) {
                $evalRunIds[] = $agentQualityEvalRunSummary->evalRunId;
            }
        }
        return $evalRunIds;
    }
}
