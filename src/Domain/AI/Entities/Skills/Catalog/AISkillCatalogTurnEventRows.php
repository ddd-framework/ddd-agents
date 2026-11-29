<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Skills\Catalog;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The stored turn events of the skill-preload site that {@see AISkillCatalogSkillLoadSources} counts, newest first.
 *
 * @phpstan-consistent-constructor
 * @property AISkillCatalogTurnEventRow[] $elements
 * @method AISkillCatalogTurnEventRow[] getElements()
 * @method AISkillCatalogTurnEventRow|null first()
 */
class AISkillCatalogTurnEventRows extends ObjectSet
{
    /** Adds the row of a stored event ({@see AISkillCatalogTurnEventRow::fromKindAndStoredPayload()}). */
    public function addStoredEvent(string $kind, mixed $storedPayload): AISkillCatalogTurnEventRow
    {
        $turnEventRow = AISkillCatalogTurnEventRow::fromKindAndStoredPayload($kind, $storedPayload);
        $this->add($turnEventRow);
        return $turnEventRow;
    }
}
