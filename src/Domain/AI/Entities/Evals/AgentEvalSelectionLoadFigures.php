<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * How the skills of one selection run came ({@see \DDD\Symfony\Commands\Agents\AgentEvalSelectionCommand::buildLoadFiguresOfRun()}):
 * the first loaded skill that is no base skill and who loaded it, whether it is an expected one, the `load_skills`
 * calls, the skills loaded beyond the expected and the base ones, and whether the decision model preloaded.
 *
 * @phpstan-consistent-constructor
 */
class AgentEvalSelectionLoadFigures extends ValueObject
{
    /** @var string|null The first loaded skill that is no base skill */
    public ?string $firstLoadedSkill = null;

    /** @var string|null Who loaded it (LoadedCapability source) */
    public ?string $firstLoadedSkillSource = null;

    /** @var bool Whether the first loaded skill is an expected one (or the base answered an expected base skill / none) */
    public bool $expectedLoadedFirst = false;

    /** @var int The `load_skills` calls of the run */
    public int $loadSkillsRounds = 0;

    /** @var string[] Skills loaded beyond the expected, the base and the roots of an expected sub-skill */
    public array $extraSkills = [];

    /** @var bool Whether the decision model preloaded a skill */
    public bool $preloadRan = false;

    /** Writes the figures into the case row, in the row's field order. */
    public function applyToCaseRow(AgentEvalCaseRow $agentEvalCaseRow): void
    {
        $agentEvalCaseRow->setValue('firstLoadedSkill', $this->firstLoadedSkill);
        $agentEvalCaseRow->setValue('firstLoadedSkillSource', $this->firstLoadedSkillSource);
        $agentEvalCaseRow->setValue('expectedLoadedFirst', $this->expectedLoadedFirst);
        $agentEvalCaseRow->setValue('loadSkillsRounds', $this->loadSkillsRounds);
        $agentEvalCaseRow->setValue('extraSkills', $this->extraSkills);
        $agentEvalCaseRow->setValue('preloadRan', $this->preloadRan);
    }
}
