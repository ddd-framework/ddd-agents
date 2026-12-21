<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Chronicles;

use DDD\Domain\AI\Entities\Chronicles\ChronicleAttention;
use DDD\Domain\AI\Entities\Chronicles\ChronicleNode;
use DDD\Domain\AI\Entities\Chronicles\ChroniclePeriod;
use DDD\Domain\AI\Services\Chronicles\ChronicleAreasService;
use DDD\Domain\AI\Services\Chronicles\ChronicleSituationService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Base\DateTime\Date;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The chronicle block of the situation: the overall day and week with the day's attention, an area only when its day
 * was urgent; an account without OVERALL reads its own areas; the block never exceeds its length; it is off without an
 * area source and when switched off.
 */
class ChronicleSituationServiceTest extends IntegrationTestCase
{
    protected ChronicleSituationService $chronicleSituationService;

    protected function setUp(): void
    {
        parent::setUp();
        static::bootTestKernel();
        /** @var ChronicleSituationService $chronicleSituationService */
        $chronicleSituationService = DDDService::instance()->getService(ChronicleSituationService::class);
        $this->chronicleSituationService = $chronicleSituationService;
    }

    protected function onTearDown(): void
    {
        $this->getAreasService()->setChronicleAreaSources([]);
        Config::resetSettingOverridesForTest();
    }

    public function testOverallLeadsAndOnlyAnUrgentAreaDayGetsALine(): void
    {
        $newestNodes = [
            'OVERALL|DAY' => $this->buildNode(1, ChronicleNode::AREA_OVERALL, ChronicleNode::INTERVAL_DAY, 2, 'A quiet day', ['look at order #812']),
            'OVERALL|WEEK' => $this->buildNode(2, ChronicleNode::AREA_OVERALL, ChronicleNode::INTERVAL_WEEK, 3, 'A busy week', []),
            'SALES|DAY' => $this->buildNode(3, 'SALES', ChronicleNode::INTERVAL_DAY, 5, 'Checkout broke', ['checkout failed for 40 orders']),
            'SUPPORT|DAY' => $this->buildNode(4, 'SUPPORT', ChronicleNode::INTERVAL_DAY, 2, 'Normal load', []),
        ];
        $situationText = $this->chronicleSituationService->composeSituationText($newestNodes, [ChronicleNode::AREA_OVERALL, 'SALES', 'SUPPORT']);
        self::assertStringStartsWith(ChronicleSituationService::SITUATION_HEADER, $situationText);
        self::assertStringContainsString('#1: A quiet day', $situationText);
        self::assertStringContainsString('  ! look at order #812', $situationText);
        self::assertStringContainsString('- OVERALL week ', $situationText);
        self::assertStringContainsString('- urgent in SALES ', $situationText);
        self::assertStringContainsString('  ! checkout failed for 40 orders', $situationText);
        self::assertStringNotContainsString('Normal load', $situationText);
    }

    public function testAnAccountWithoutOverallReadsItsOwnAreasAndTheBlockKeepsItsLength(): void
    {
        $newestNodes = ['SUPPORT|DAY' => $this->buildNode(4, 'SUPPORT', ChronicleNode::INTERVAL_DAY, 2, 'Normal load', [])];
        $situationText = $this->chronicleSituationService->composeSituationText($newestNodes, ['SUPPORT']);
        self::assertStringContainsString('- SUPPORT ', $situationText);
        Config::overrideSettingForTest('AI.chronicle.situationMaxCharacters', 40);
        self::assertSame('', $this->chronicleSituationService->composeSituationText($newestNodes, ['SUPPORT']));
    }

    public function testNoBlockWithoutAnAreaSourceOrWhenSwitchedOff(): void
    {
        $account = new Account();
        $account->id = 7;
        $this->getAreasService()->setChronicleAreaSources([]);
        self::assertFalse($this->chronicleSituationService->isSituationActive());
        self::assertNull($this->chronicleSituationService->composeSituationTextForAccount($account));
        $this->getAreasService()->setChronicleAreaSources([new ChronicleAreaSourceDouble('SALES')]);
        self::assertTrue($this->chronicleSituationService->isSituationActive());
        Config::overrideSettingForTest('AI.chronicle.situation', false);
        self::assertFalse($this->chronicleSituationService->isSituationActive());
        self::assertNull($this->chronicleSituationService->composeSituationTextForAccount($account));
    }

    /**
     * @param string[] $attentionItems
     */
    protected function buildNode(int $id, string $area, string $periodType, int $importance, string $headline, array $attentionItems): ChronicleNode
    {
        $chroniclePeriod = ChroniclePeriod::containing($periodType, ChroniclePeriod::yesterday());
        $chronicleNode = new ChronicleNode();
        $chronicleNode->id = $id;
        $chronicleNode->area = $area;
        $chronicleNode->periodType = $periodType;
        $chronicleNode->periodFrom = Date::fromString($chroniclePeriod->firstDay);
        $chronicleNode->periodTo = Date::fromString($chroniclePeriod->lastDay);
        $chronicleNode->importance = $importance;
        $chronicleNode->headline = $headline;
        $chronicleNode->attention = ChronicleAttention::fromModelItems($attentionItems);
        return $chronicleNode;
    }

    protected function getAreasService(): ChronicleAreasService
    {
        /** @var ChronicleAreasService $chronicleAreasService */
        $chronicleAreasService = DDDService::instance()->getService(ChronicleAreasService::class);
        return $chronicleAreasService;
    }
}
