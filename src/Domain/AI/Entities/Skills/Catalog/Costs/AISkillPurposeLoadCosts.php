<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Skills\Catalog\Costs;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The load costs of the registered purposes, in registration order.
 *
 * @property AISkillPurposeLoadCost[] $elements
 * @method AISkillPurposeLoadCost[] getElements()
 * @method AISkillPurposeLoadCost|null first()
 * @phpstan-consistent-constructor
 */
class AISkillPurposeLoadCosts extends ObjectSet
{
}
