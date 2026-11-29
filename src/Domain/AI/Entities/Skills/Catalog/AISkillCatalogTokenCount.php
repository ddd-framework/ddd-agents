<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Skills\Catalog;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The token cost of one named part of a tool's wire schema (a parameter, a shared definition): the list form of the
 * keyed maps of {@see AISkillCatalogToolComponents}, which keeps its shape on the wire when it is empty.
 *
 * @phpstan-consistent-constructor
 */
class AISkillCatalogTokenCount extends ValueObject
{
    /** @var string The name of the parameter or definition */
    public string $name = '';

    /** @var int Its tokens in the wire schema */
    public int $tokens = 0;

    /**
     * The list of a map of name => tokens, in the map's order.
     *
     * @param array<string, int> $tokensByName
     * @return static[]
     */
    public static function listFromMap(array $tokensByName): array
    {
        $tokenCounts = [];
        foreach ($tokensByName as $name => $tokens) {
            $tokenCount = new static();
            $tokenCount->name = (string)$name;
            $tokenCount->tokens = (int)$tokens;
            $tokenCounts[] = $tokenCount;
        }
        return $tokenCounts;
    }
}
