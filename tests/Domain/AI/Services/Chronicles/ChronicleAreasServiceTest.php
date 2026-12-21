<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Chronicles;

use DDD\Domain\AI\Entities\Chronicles\ChronicleNode;
use DDD\Domain\AI\Entities\Chronicles\ChroniclePeriod;
use DDD\Domain\AI\Services\Chronicles\ChronicleAreasService;
use DDD\Domain\AI\Services\Chronicles\ChronicleWriterService;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The areas of the chronicle come from the host's area sources: without one the chronicle is off; an invalid or
 * repeated name is left out; OVERALL follows the host's areas unless switched off; an account reads the areas its
 * rights predicate answers, OVERALL first. The writer asks the area's source for its fact sheet and refuses an unknown
 * area and a period that is not over.
 */
class ChronicleAreasServiceTest extends IntegrationTestCase
{
    protected ChronicleAreasService $chronicleAreasService;

    protected function setUp(): void
    {
        parent::setUp();
        static::bootTestKernel();
        /** @var ChronicleAreasService $chronicleAreasService */
        $chronicleAreasService = DDDService::instance()->getService(ChronicleAreasService::class);
        $this->chronicleAreasService = $chronicleAreasService;
    }

    protected function onTearDown(): void
    {
        $this->chronicleAreasService->setChronicleAreaSources([]);
        Config::resetSettingOverridesForTest();
    }

    public function testWithoutAnAreaSourceTheChronicleIsOff(): void
    {
        $this->chronicleAreasService->setChronicleAreaSources([]);
        self::assertFalse($this->chronicleAreasService->isChronicleActive());
        self::assertSame([], $this->chronicleAreasService->getAreaNamesInWriteOrder());
    }

    public function testInvalidAndRepeatedNamesAreLeftOutAndOverallComesLast(): void
    {
        $this->chronicleAreasService->setChronicleAreaSources([
            new ChronicleAreaSourceDouble('SALES'),
            new ChronicleAreaSourceDouble('OVERALL'),
            new ChronicleAreaSourceDouble('support'),
            new ChronicleAreaSourceDouble('SALES'),
            new ChronicleAreaSourceDouble('SUPPORT'),
        ]);
        self::assertTrue($this->chronicleAreasService->isChronicleActive());
        self::assertSame(['SALES', 'SUPPORT', ChronicleNode::AREA_OVERALL], $this->chronicleAreasService->getAreaNamesInWriteOrder());

        Config::overrideSettingForTest('AI.chronicle.overallEntry', false);
        self::assertSame(['SALES', 'SUPPORT'], $this->chronicleAreasService->getAreaNamesInWriteOrder());
    }

    public function testAnAccountReadsTheAreasItsRightsAnswerOverallFirst(): void
    {
        $this->chronicleAreasService->setChronicleAreaSources([new ChronicleAreaSourceDouble('SALES'), new ChronicleAreaSourceDouble('SUPPORT')]);
        $this->replaceService(AgentAccountRightsService::class, new ChronicleAreaReaderRightsDouble(['SUPPORT', ChronicleNode::AREA_OVERALL]));
        $account = new Account();
        $account->id = 7;
        self::assertSame([ChronicleNode::AREA_OVERALL, 'SUPPORT'], $this->chronicleAreasService->findReadableAreaNamesOfAccount($account));
        self::assertSame([], $this->chronicleAreasService->findReadableAreaNamesOfAccount(null));
    }

    public function testTheWriterAsksTheAreasSourceForItsFactSheet(): void
    {
        $areaSource = new ChronicleAreaSourceDouble('SALES');
        $this->chronicleAreasService->setChronicleAreaSources([$areaSource]);
        /** @var ChronicleWriterService $chronicleWriterService */
        $chronicleWriterService = DDDService::instance()->getService(ChronicleWriterService::class);
        $chroniclePeriod = ChroniclePeriod::containing(ChronicleNode::INTERVAL_DAY, '2026-11-25');
        $chronicleFactSheet = $chronicleWriterService->composeFactSheet('SALES', $chroniclePeriod);
        self::assertCount(1, $areaSource->askedPeriods);
        self::assertSame(14.0, $chronicleFactSheet->facts->findValue('orders'));
        self::assertSame([812], $chronicleFactSheet->references->getIdsOfKind('ORDER'));
        $modelText = $chronicleFactSheet->toModelText();
        self::assertStringContainsString('The area covers: Orders and their deliveries.', $modelText);
        self::assertStringContainsString("## Orders\n- orders placed: 14", $modelText);
        self::assertStringContainsString('- order #812 was refunded twice', $modelText);
    }

    public function testTheWriterRefusesAnUnknownAreaAndAPeriodThatIsNotOver(): void
    {
        $this->chronicleAreasService->setChronicleAreaSources([new ChronicleAreaSourceDouble('SALES')]);
        /** @var ChronicleWriterService $chronicleWriterService */
        $chronicleWriterService = DDDService::instance()->getService(ChronicleWriterService::class);
        $todayPeriod = ChroniclePeriod::containing(ChronicleNode::INTERVAL_DAY, ChroniclePeriod::today());
        $unknownAreaResult = $chronicleWriterService->writeNodeAndReport('BILLING', $todayPeriod->previous(), ChronicleNode::GENERATED_BY_CONSOLE, null, false);
        self::assertStringContainsString('unknown chronicle area "BILLING"', (string)$unknownAreaResult->error);
        $this->expectException(BadRequestException::class);
        $chronicleWriterService->writeNode('SALES', $todayPeriod, ChronicleNode::GENERATED_BY_CONSOLE);
    }

    public function testTheDuePeriodsAreTheCatchUpDaysThenTheFinishedWeekMonthAndYear(): void
    {
        Config::overrideSettingForTest('AI.chronicle.catchUpDays', 3);
        /** @var ChronicleWriterService $chronicleWriterService */
        $chronicleWriterService = DDDService::instance()->getService(ChronicleWriterService::class);
        $duePeriods = $chronicleWriterService->findDuePeriods();
        $periodTypes = [];
        foreach ($duePeriods as $duePeriod) {
            $periodTypes[] = $duePeriod->periodType;
            self::assertTrue($duePeriod->isOver());
        }
        self::assertSame(['DAY', 'DAY', 'DAY', 'WEEK', 'MONTH', 'YEAR'], $periodTypes);
        self::assertSame(ChroniclePeriod::yesterday(), $duePeriods[2]->firstDay);
    }
}
