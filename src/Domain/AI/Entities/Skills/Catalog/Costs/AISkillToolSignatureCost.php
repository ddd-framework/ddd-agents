<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Skills\Catalog\Costs;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One tool in the two forms a model call can carry it: the native wire schema and the callTool signature.
 *
 * @phpstan-consistent-constructor
 */
class AISkillToolSignatureCost extends ValueObject
{
    /** @var string The tool */
    public string $name = '';

    /** @var int Tokens of its native wire schema */
    public int $nativeTokens = 0;

    /** @var int Tokens of its callTool signature */
    public int $signatureTokens = 0;

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->name);
    }
}
