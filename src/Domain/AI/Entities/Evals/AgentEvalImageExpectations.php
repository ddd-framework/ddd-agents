<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The pictures of a picture check after an evaluation run ({@see AgentEvalImageExpectation}), in block order.
 *
 * @property AgentEvalImageExpectation[] $elements
 * @method AgentEvalImageExpectation[] getElements()
 * @method AgentEvalImageExpectation|null first()
 * @phpstan-consistent-constructor
 */
class AgentEvalImageExpectations extends ObjectSet
{
}
