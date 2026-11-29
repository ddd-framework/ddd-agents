<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Skills\Catalog;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The token cost of one named part of a tool's wire schema (a parameter, a shared definition): the list form of the
 * keyed maps of {@see AISkillCatalogToolComponents}, an element of {@see AISkillCatalogTokenCounts}.
 *
 * @phpstan-consistent-constructor
 */
class AISkillCatalogTokenCount extends ValueObject
{
    /** @var string The name of the parameter or definition */
    public string $name = '';

    /** @var int Its tokens in the wire schema */
    public int $tokens = 0;
}
