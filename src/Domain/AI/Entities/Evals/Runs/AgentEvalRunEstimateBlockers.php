<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals\Runs;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The reasons a run of an estimate cannot start ({@see AgentEvalRunEstimateBlocker}), each code once, the first added
 * first.
 *
 * @property AgentEvalRunEstimateBlocker[] $elements
 * @method AgentEvalRunEstimateBlocker[] getElements()
 * @method AgentEvalRunEstimateBlocker|null first()
 * @method AgentEvalRunEstimateBlocker|null getByUniqueKey(string $uniqueKey)
 * @phpstan-consistent-constructor
 */
class AgentEvalRunEstimateBlockers extends ObjectSet
{
    /** Adds a reason (a code already named stays as it is). */
    public function addBlocker(string $code, string $message): void
    {
        $agentEvalRunEstimateBlocker = AgentEvalRunEstimateBlocker::withCodeAndMessage($code, $message);
        if ($this->getByUniqueKey($agentEvalRunEstimateBlocker->uniqueKey()) === null) {
            $this->add($agentEvalRunEstimateBlocker);
        }
    }

    /** Whether the code is among the reasons. */
    public function hasCode(string $code): bool
    {
        return $this->getByUniqueKey(AgentEvalRunEstimateBlocker::withCodeAndMessage($code, '')->uniqueKey()) !== null;
    }
}
