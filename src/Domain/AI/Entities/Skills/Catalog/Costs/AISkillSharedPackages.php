<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Skills\Catalog\Costs;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The packages several skills of a load cost bind.
 *
 * @property AISkillSharedPackage[] $elements
 * @method AISkillSharedPackage[] getElements()
 * @method AISkillSharedPackage|null first()
 * @phpstan-consistent-constructor
 */
class AISkillSharedPackages extends ObjectSet
{
}
