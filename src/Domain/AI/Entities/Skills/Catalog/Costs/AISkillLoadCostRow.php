<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Skills\Catalog\Costs;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One skill of a load cost ({@see AISkillLoadCost}): its instruction and tool tokens and the tool tokens it adds to
 * the set (a tool an earlier skill of the set brings is paid once).
 *
 * @phpstan-consistent-constructor
 */
class AISkillLoadCostRow extends ValueObject
{
    /** @var string The skill */
    public string $skill = '';

    /** @var bool Whether it is a base skill */
    public bool $isBaseSkill = false;

    /** @var int Tokens of its instruction */
    public int $instructionTokens = 0;

    /** @var int Tokens of all its tool schemas */
    public int $toolDefTokens = 0;

    /** @var int Tokens of the tool schemas no earlier skill of the set brought */
    public int $newToolDefTokens = 0;

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->skill);
    }
}
