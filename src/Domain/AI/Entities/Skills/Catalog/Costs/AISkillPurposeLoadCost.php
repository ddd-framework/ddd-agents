<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Skills\Catalog\Costs;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The skill part of the prompt at the start of one purpose's conversation
 * ({@see \DDD\Symfony\Commands\Agents\SkillTokenMapCommand::buildPurposeLoadCosts()}): the base skills and the
 * purpose's `preloadSkillNames` loaded, the catalog lines of the roots the purpose still offers (its rail when it has
 * one). The purpose's own text is not counted.
 *
 * @phpstan-consistent-constructor
 */
class AISkillPurposeLoadCost extends ValueObject
{
    /** @var string The purpose */
    public string $purposeName = '';

    /** @var string[] The skills the purpose preloads */
    public array $preloadSkillNames = [];

    /** @var bool Whether the purpose bounds what may be loaded (`allowedLoadSkillNames`) */
    public bool $hasRail = false;

    /** @var AISkillLoadCost The load cost of the base skills plus the preloaded ones, with the purpose's catalog lines */
    public AISkillLoadCost $loadCost;

    public function __construct()
    {
        parent::__construct();
        $this->loadCost = new AISkillLoadCost();
    }
}
