<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Skills\Catalog;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The registered purposes with their runs of a period ({@see AISkillCatalogPurposeUsage}), in the order of the
 * registry.
 *
 * @property AISkillCatalogPurposeUsage[] $elements
 * @method AISkillCatalogPurposeUsage[] getElements()
 * @method AISkillCatalogPurposeUsage|null first()
 * @method AISkillCatalogPurposeUsage|null getByUniqueKey(string $uniqueKey)
 */
class AISkillCatalogPurposeUsages extends ObjectSet
{
}
