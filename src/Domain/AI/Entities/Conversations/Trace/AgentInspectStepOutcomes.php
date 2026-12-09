<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The outcomes of the steps the files of a page belong to, one per step.
 *
 * @property AgentInspectStepOutcome[] $elements
 * @method AgentInspectStepOutcome[] getElements()
 * @method AgentInspectStepOutcome|null first()
 * @method AgentInspectStepOutcome|null getByUniqueKey(string $uniqueKey)
 */
class AgentInspectStepOutcomes extends ObjectSet
{
}
