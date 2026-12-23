<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals\Runs;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The cost caps of an estimate an operator can pick with one click ({@see AgentEvalRunCapPreset}), the smallest first.
 *
 * @property AgentEvalRunCapPreset[] $elements
 * @method AgentEvalRunCapPreset[] getElements()
 * @method AgentEvalRunCapPreset|null first()
 * @method AgentEvalRunCapPreset|null getByUniqueKey(string $uniqueKey)
 * @phpstan-consistent-constructor
 */
class AgentEvalRunCapPresets extends ObjectSet
{
}
