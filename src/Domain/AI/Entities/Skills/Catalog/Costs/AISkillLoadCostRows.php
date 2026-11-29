<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Skills\Catalog\Costs;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The skills of a load cost, in load order.
 *
 * @property AISkillLoadCostRow[] $elements
 * @method AISkillLoadCostRow[] getElements()
 * @method AISkillLoadCostRow|null first()
 * @phpstan-consistent-constructor
 */
class AISkillLoadCostRows extends ObjectSet
{
}
