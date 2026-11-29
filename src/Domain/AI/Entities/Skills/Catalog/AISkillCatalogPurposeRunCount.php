<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Skills\Catalog;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The root conversations started with one purpose in a period, and how many of them are closed as completed.
 * Element of {@see AISkillCatalogPurposeRunCounts}.
 *
 * @phpstan-consistent-constructor
 */
class AISkillCatalogPurposeRunCount extends ValueObject
{
    /** @var string The name of the purpose */
    public string $purposeName = '';

    /** @var int The root conversations started with the purpose */
    public int $runCount = 0;

    /** @var int Of these, the ones closed as completed */
    public int $finishedRunCount = 0;

    /**
     * @param string $purposeName
     * @return string the key of the count of that purpose
     */
    public static function uniqueKeyForPurposeName(string $purposeName): string
    {
        return static::uniqueKeyStatic($purposeName);
    }

    /** One count per purpose. */
    public function uniqueKey(): string
    {
        return static::uniqueKeyForPurposeName($this->purposeName);
    }
}
