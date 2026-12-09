<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Skills;

use DDD\Domain\AI\Entities\Skills\AISkill;
use DDD\Domain\AI\Entities\Skills\AISkills;
use DDD\Domain\AI\Services\Skills\AISkillsService;
use PHPUnit\Framework\TestCase;

/** The frontmatter key `minReasoningEffort` of a skill: read, listed as a known key, and the highest of a loaded set. */
class AISkillMinReasoningEffortTest extends TestCase
{
    public function testTheFrontmatterValueIsReadAsOneOfTheThreeEffortsOrIgnored(): void
    {
        self::assertSame('medium', AISkill::readMinReasoningEffortOfFrontmatter('medium'));
        self::assertSame('high', AISkill::readMinReasoningEffortOfFrontmatter(' High '));
        self::assertNull(AISkill::readMinReasoningEffortOfFrontmatter('maximal'));
        self::assertNull(AISkill::readMinReasoningEffortOfFrontmatter(2));
        self::assertNull(AISkill::readMinReasoningEffortOfFrontmatter(null));
        self::assertContains('minReasoningEffort', AISkillsService::SKILL_FRONTMATTER_KEYS);
    }

    public function testTheHighestFloorOfTheLoadedSkillsWins(): void
    {
        $aISkills = new AISkills();
        self::assertNull($aISkills->findHighestMinReasoningEffort());
        foreach (['Agent.Files' => 'medium', 'Agent.Tasks' => null, 'Agent.Web.Search' => 'low'] as $skillName => $minReasoningEffort) {
            $aISkill = new AISkill();
            $aISkill->name = $skillName;
            $aISkill->minReasoningEffort = $minReasoningEffort;
            $aISkills->add($aISkill);
        }
        self::assertSame('medium', $aISkills->findHighestMinReasoningEffort());
    }
}
