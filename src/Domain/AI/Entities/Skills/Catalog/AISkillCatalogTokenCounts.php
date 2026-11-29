<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Skills\Catalog;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * A list of names with their token cost ({@see AISkillCatalogTokenCount}), e.g. the parameters or the shared `$def`s
 * of one tool's wire schema ({@see AISkillCatalogToolComponents}), in the order of the map it was built from.
 *
 * @phpstan-consistent-constructor
 * @property AISkillCatalogTokenCount[] $elements
 * @method AISkillCatalogTokenCount[] getElements()
 * @method AISkillCatalogTokenCount|null first()
 * @method AISkillCatalogTokenCount|null getByUniqueKey(string $uniqueKey)
 */
class AISkillCatalogTokenCounts extends ObjectSet
{
    /**
     * The token counts of a map of name => tokens, in the map's order.
     *
     * @param array<string, int> $tokensByName
     * @return static
     */
    public static function fromMap(array $tokensByName): static
    {
        $tokenCounts = new static();
        foreach ($tokensByName as $name => $tokens) {
            $tokenCount = new AISkillCatalogTokenCount();
            $tokenCount->name = (string)$name;
            $tokenCount->tokens = (int)$tokens;
            $tokenCounts->add($tokenCount);
        }
        return $tokenCounts;
    }
}
