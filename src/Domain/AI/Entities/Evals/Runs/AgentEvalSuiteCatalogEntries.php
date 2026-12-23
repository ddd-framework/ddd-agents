<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals\Runs;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The suites an operator can select ({@see AgentEvalSuiteCatalogEntry}), in the order of the configuration.
 *
 * @property AgentEvalSuiteCatalogEntry[] $elements
 * @method AgentEvalSuiteCatalogEntry[] getElements()
 * @method AgentEvalSuiteCatalogEntry|null first()
 * @method AgentEvalSuiteCatalogEntry|null getByUniqueKey(string $uniqueKey)
 * @phpstan-consistent-constructor
 */
class AgentEvalSuiteCatalogEntries extends ObjectSet
{
}
