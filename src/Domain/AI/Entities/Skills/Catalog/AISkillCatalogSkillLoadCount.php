<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Skills\Catalog;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * How often one skill was asked for through the skill-loading tool in a period. Element of
 * {@see AISkillCatalogSkillLoadCounts}.
 *
 * @phpstan-consistent-constructor
 */
class AISkillCatalogSkillLoadCount extends ValueObject
{
    /** @var string The skill name as the call named it */
    public string $skillName = '';

    /** @var int Calls of the skill-loading tool that named the skill */
    public int $loadCount = 0;
}
