<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals\Runs;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The cases a suite offers ({@see AgentEvalSuiteCatalogCase}), each case id once, in the order of its fixtures.
 *
 * @property AgentEvalSuiteCatalogCase[] $elements
 * @method AgentEvalSuiteCatalogCase[] getElements()
 * @method AgentEvalSuiteCatalogCase|null first()
 * @method AgentEvalSuiteCatalogCase|null getByUniqueKey(string $uniqueKey)
 * @phpstan-consistent-constructor
 */
class AgentEvalSuiteCatalogCases extends ObjectSet
{
}
