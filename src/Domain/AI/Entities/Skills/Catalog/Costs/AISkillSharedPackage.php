<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Skills\Catalog\Costs;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A package that several skills of a load cost bind ({@see AISkillLoadCost::$packagesBoundBySeveralSkills}).
 *
 * @phpstan-consistent-constructor
 */
class AISkillSharedPackage extends ValueObject
{
    /** @var string The package */
    public string $packageName = '';

    /** @var string[] The skills of the set that bind it */
    public array $skillNames = [];

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->packageName);
    }
}
