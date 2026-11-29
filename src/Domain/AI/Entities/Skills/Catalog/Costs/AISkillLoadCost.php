<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Skills\Catalog\Costs;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The skill part of the prompt for the base skills plus a combination
 * ({@see \DDD\Symfony\Commands\Agents\SkillTokenMapCommand::buildLoadCost()}): each skill's instruction, every tool
 * schema once, the catalog lines of the offered roots that are no base skill, and the packages bound by several skills.
 *
 * @phpstan-consistent-constructor
 */
class AISkillLoadCost extends ValueObject
{
    /** @var string[] The base skills */
    public array $baseSkillNames = [];

    /** @var string[] The named combination */
    public array $combinationSkillNames = [];

    /** @var string[] Named skills the catalog does not know */
    public array $unknownSkillNames = [];

    /** @var int Catalog lines of the offered roots that are no base skill */
    public int $catalogLineCount = 0;

    /** @var int Tokens of those lines */
    public int $catalogLineTokens = 0;

    /** @var AISkillLoadCostRows The loaded skills */
    public AISkillLoadCostRows $skills;

    /** @var int Tokens of the instructions */
    public int $instructionTokens = 0;

    /** @var int Distinct tools of the set */
    public int $toolCount = 0;

    /** @var int Tokens of the tool schemas, each once */
    public int $toolDefTokens = 0;

    /** @var int Catalog lines + instructions + tool schemas */
    public int $total = 0;

    /** @var AISkillSharedPackages Packages bound by more than one skill of the set */
    public AISkillSharedPackages $packagesBoundBySeveralSkills;

    public function __construct()
    {
        parent::__construct();
        $this->skills = new AISkillLoadCostRows();
        $this->packagesBoundBySeveralSkills = new AISkillSharedPackages();
    }
}
