<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The patterns of a drive check after an evaluation run ({@see AgentEvalDrivePathExpectation}), in block order:
 * `present` first, then `absent`.
 *
 * @property AgentEvalDrivePathExpectation[] $elements
 * @method AgentEvalDrivePathExpectation[] getElements()
 * @method AgentEvalDrivePathExpectation|null first()
 * @phpstan-consistent-constructor
 */
class AgentEvalDrivePathExpectations extends ObjectSet
{
}
