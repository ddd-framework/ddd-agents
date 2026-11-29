<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Admin;

use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentBudgetMeter;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentBudgetMeters;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentControlPanelSpace;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentControlPanelSpaces;
use DDD\Domain\AI\Entities\Conversations\Quality\AgentQualityFailureGroups;
use DDD\Domain\AI\Entities\Conversations\Quality\AgentQualityFailureKind;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogSkillLoadCounts;
use DDD\Infrastructure\Base\DateTime\Date;
use DDD\Presentation\Api\Admin\ControlPanel\Dtos\AdminAgentBudgetsGetResponseDto;
use DDD\Presentation\Api\Admin\ControlPanel\Dtos\AdminAgentSpacesGetResponseDto;
use DDD\Presentation\Api\Admin\Quality\Dtos\AdminAgentQualityFailuresGetResponseDto;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The lists of the admin endpoints are object sets: on the wire each is an object with its `elements` (and, for a
 * set that carries them, its own figures beside), never a bare list.
 */
class AdminAgentListSetsWireShapeTest extends IntegrationTestCase
{
    public function testTheFailureGroupsAreASetWithTheirFiguresBeside(): void
    {
        $agentQualityFailureGroups = new AgentQualityFailureGroups();
        $agentQualityFailureGroups->addOccurrence(AgentQualityFailureKind::RUN_STUCK, null, null, null, 7, null);
        $agentQualityFailureGroups->addOccurrence(AgentQualityFailureKind::RUN_STUCK, null, null, null, 8, null);
        $agentQualityFailureGroups->isTruncated = true;
        $responseDto = new AdminAgentQualityFailuresGetResponseDto();
        $responseDto->rangeFrom = new Date('2026-11-01');
        $responseDto->rangeTo = new Date('2026-11-07');
        $responseDto->failures = $agentQualityFailureGroups;

        $wire = $this->serialize($responseDto);

        self::assertCount(1, $wire['failures']['elements'], 'one group per kind, tool, model and code');
        self::assertSame(2, $wire['failures']['elements'][0]['count']);
        self::assertTrue($wire['failures']['isTruncated']);
    }

    public function testTheMetersAndTheSpacesAreSets(): void
    {
        $agentBudgetMeters = new AgentBudgetMeters();
        $agentBudgetMeters->addMeter(AgentBudgetMeter::forKind(AgentBudgetMeter::KIND_TOTAL, 1.5));
        $agentBudgetMeters->addMeter(AgentBudgetMeter::forKind(AgentBudgetMeter::KIND_TOTAL, 2.5));
        $budgetsResponseDto = new AdminAgentBudgetsGetResponseDto();
        $budgetsResponseDto->budgets = $agentBudgetMeters;
        $budgetsWire = $this->serialize($budgetsResponseDto);
        self::assertCount(1, $budgetsWire['budgets']['elements'], 'a meter of the same kind replaces the one before');
        self::assertSame(2.5, $budgetsWire['budgets']['elements'][0]['spentInUSD']);
        self::assertSame(AgentBudgetMeters::SPEND_SOURCE_MESSAGE_ROWS, $budgetsWire['budgets']['spendSource']);

        $agentControlPanelSpaces = new AgentControlPanelSpaces();
        $agentControlPanelSpace = new AgentControlPanelSpace();
        $agentControlPanelSpace->agentSpaceId = 4;
        $agentControlPanelSpace->conversationCount = 3;
        $agentControlPanelSpaces->add($agentControlPanelSpace);
        $spacesResponseDto = new AdminAgentSpacesGetResponseDto();
        $spacesResponseDto->rangeFrom = new Date('2026-11-01');
        $spacesResponseDto->rangeTo = new Date('2026-11-07');
        $spacesResponseDto->spaces = $agentControlPanelSpaces;
        self::assertSame(4, $this->serialize($spacesResponseDto)['spaces']['elements'][0]['agentSpaceId']);
    }

    public function testTheSkillLoadCountsAreASet(): void
    {
        $serialized = json_decode((string)json_encode(AISkillCatalogSkillLoadCounts::fromArgumentTexts(['{"skill_names":["A.Skill"]}'])->toObject(forPersistence: false)), true);

        self::assertSame('A.Skill', $serialized['elements'][0]['skillName']);
        self::assertSame(1, $serialized['countedCallCount']);
    }

    /**
     * @param object $responseDto
     * @return array<string, mixed>
     */
    protected function serialize(object $responseDto): array
    {
        return json_decode((string)$responseDto->toJSON(forPersistence: false), true);
    }
}
