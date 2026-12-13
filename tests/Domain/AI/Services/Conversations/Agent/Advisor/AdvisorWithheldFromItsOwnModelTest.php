<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\Advisor;

use DDD\Domain\AI\Entities\Conversations\Agent\OfferedSkillCatalog;
use DDD\Domain\AI\Entities\Skills\AISkill;
use DDD\Domain\AI\Entities\Skills\AISkillOfferRestrictions;
use DDD\Domain\AI\Entities\Skills\AISkills;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A skill the model gains nothing from is not offered to it: Agent.Advisor on the advisor's own model (or a stronger
 * one) is dropped from the offer, recorded under its own step; every other skill stays.
 */
class AdvisorWithheldFromItsOwnModelTest extends UnitTestCase
{
    public function testTheOfferLeavesOutTheSkillsWithheldFromTheModel(): void
    {
        $catalog = new AISkills();
        foreach ([AISkill::AGENT_ADVISOR, 'Agent.Files'] as $skillName) {
            $aISkill = new AISkill();
            $aISkill->name = $skillName;
            $catalog->add($aISkill);
        }
        $aISkillOfferRestrictions = new AISkillOfferRestrictions();

        self::assertTrue(OfferedSkillCatalog::buildFor($catalog, $aISkillOfferRestrictions, null)->isOffered(AISkill::AGENT_ADVISOR));

        $aISkillOfferRestrictions->modelWithheldSkillNames = [AISkill::AGENT_ADVISOR];
        $offeredSkillCatalog = OfferedSkillCatalog::buildFor($catalog, $aISkillOfferRestrictions, null);
        self::assertFalse($offeredSkillCatalog->isOffered(AISkill::AGENT_ADVISOR));
        self::assertTrue($offeredSkillCatalog->isOffered('Agent.Files'));
        self::assertSame('modelWithheld', $offeredSkillCatalog->getRejectionStep(AISkill::AGENT_ADVISOR));
    }
}
