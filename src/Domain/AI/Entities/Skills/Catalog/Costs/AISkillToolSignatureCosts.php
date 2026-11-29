<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Skills\Catalog\Costs;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The tools of a signature cost, in package order.
 *
 * @property AISkillToolSignatureCost[] $elements
 * @method AISkillToolSignatureCost[] getElements()
 * @method AISkillToolSignatureCost|null first()
 * @phpstan-consistent-constructor
 */
class AISkillToolSignatureCosts extends ObjectSet
{
}
