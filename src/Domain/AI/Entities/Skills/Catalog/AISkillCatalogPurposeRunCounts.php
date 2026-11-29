<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Skills\Catalog;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The run counts of a period, one per purpose ({@see AISkillCatalogPurposeRunCount}).
 *
 * @property AISkillCatalogPurposeRunCount[] $elements
 * @method AISkillCatalogPurposeRunCount[] getElements()
 * @method AISkillCatalogPurposeRunCount|null first()
 * @method AISkillCatalogPurposeRunCount|null getByUniqueKey(string $uniqueKey)
 */
class AISkillCatalogPurposeRunCounts extends ObjectSet
{
    /**
     * @param string $purposeName
     * @return AISkillCatalogPurposeRunCount|null the count of that purpose; null when it had no run
     */
    public function getByPurposeName(string $purposeName): ?AISkillCatalogPurposeRunCount
    {
        return $this->getByUniqueKey(AISkillCatalogPurposeRunCount::uniqueKeyForPurposeName($purposeName));
    }
}
