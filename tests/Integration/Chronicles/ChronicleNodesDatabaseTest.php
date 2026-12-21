<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Chronicles;

use DDD\Domain\AI\Entities\Chronicles\ChronicleNode;
use DDD\Domain\AI\Entities\Chronicles\ChroniclePeriod;
use DDD\Domain\AI\Entities\Chronicles\ChronicleReference;
use DDD\Domain\AI\Services\Chronicles\ChronicleAreasService;
use DDD\Domain\AI\Services\Chronicles\ChronicleNodesService;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Domain\AI\Services\Chronicles\ChronicleAreaReaderRightsDouble;
use DDD\Tests\Agents\Domain\AI\Services\Chronicles\ChronicleAreaSourceDouble;
use DDD\Tests\Agents\Support\DatabaseTestCase;

/**
 * The chronicle on both engines: the writer stores one entry per area and period with the source's numbers and
 * records, answers an existing entry unchanged (a rewrite replaces it), reads the previous entry for continuity, writes
 * a roll-up from the entries it covers and the overall entry from the area entries; a failed answer stores nothing and
 * is reported without stopping the run; an account reads only the areas its rights answer.
 */
class ChronicleNodesDatabaseTest extends DatabaseTestCase
{
    protected ChronicleWriterServiceWithScriptedTextDouble $chronicleWriterService;

    protected ChronicleAreasService $chronicleAreasService;

    protected function setUp(): void
    {
        parent::setUp();
        /** @var ChronicleAreasService $chronicleAreasService */
        $chronicleAreasService = DDDService::instance()->getService(ChronicleAreasService::class);
        $this->chronicleAreasService = $chronicleAreasService;
        $this->setUpAreaSources();
        $this->chronicleWriterService = new ChronicleWriterServiceWithScriptedTextDouble();
    }

    protected function onTearDown(): void
    {
        if (isset($this->chronicleAreasService)) {
            $this->chronicleAreasService->setChronicleAreaSources([]);
        }
    }

    public function testAnEntryIsStoredOnceWithTheSourcesNumbersAndRecords(): void
    {
        $dayPeriod = ChroniclePeriod::containing(ChronicleNode::INTERVAL_DAY, '2026-11-25');
        $writeResult = $this->chronicleWriterService->writeNode('SALES', $dayPeriod, ChronicleNode::GENERATED_BY_CONSOLE);
        self::assertTrue($writeResult->written);
        $chronicleNode = $this->getNodesService()->findByCoverageAsSystem('SALES', ChronicleNode::INTERVAL_DAY, $dayPeriod->getFirstDate());
        self::assertSame((int)$writeResult->nodeId, (int)$chronicleNode?->id);
        self::assertSame('Headline 1', $chronicleNode->headline);
        self::assertSame(14.0, $chronicleNode->facts?->findValue('orders'));
        self::assertSame([812], $chronicleNode->references?->getIdsOfKind('ORDER'));
        self::assertSame(['look at order #812'], $chronicleNode->getAttentionItems());
        self::assertSame('TEST.MODEL', $chronicleNode->aiModelName);

        $againResult = $this->chronicleWriterService->writeNode('SALES', $dayPeriod, ChronicleNode::GENERATED_BY_CONSOLE);
        self::assertFalse($againResult->written);
        self::assertSame($writeResult->nodeId, $againResult->nodeId);
        self::assertCount(1, $this->chronicleWriterService->sentFactSheetTexts, 'an existing entry is not written again');

        $rewriteResult = $this->chronicleWriterService->writeNode('SALES', $dayPeriod, ChronicleNode::GENERATED_BY_CONSOLE, null, true);
        self::assertTrue($rewriteResult->written);
        self::assertSame($writeResult->nodeId, $rewriteResult->nodeId, 'a rewrite replaces the entry');
    }

    public function testTheNextDayReadsThePreviousEntryAndAWeekItsDays(): void
    {
        $firstDay = ChroniclePeriod::containing(ChronicleNode::INTERVAL_DAY, '2026-11-23');
        $this->chronicleWriterService->writeNode('SALES', $firstDay, ChronicleNode::GENERATED_BY_CONSOLE);
        $this->chronicleWriterService->writeNode('SALES', $firstDay->next(), ChronicleNode::GENERATED_BY_CONSOLE);
        self::assertStringContainsString('Headline 1', $this->chronicleWriterService->sentPreviousNodeTexts[1]);

        $weekPeriod = ChroniclePeriod::containing(ChronicleNode::INTERVAL_WEEK, '2026-11-23');
        $weekResult = $this->chronicleWriterService->writeNode('SALES', $weekPeriod, ChronicleNode::GENERATED_BY_CONSOLE);
        $weekFactSheetText = end($this->chronicleWriterService->sentFactSheetTexts);
        self::assertStringContainsString('## Entries of the shorter periods this one covers', $weekFactSheetText);
        self::assertStringContainsString('only 2 of 7 DAY entries exist', $weekFactSheetText);
        $weekNode = $this->getNodesService()->findByCoverageAsSystem('SALES', ChronicleNode::INTERVAL_WEEK, $weekPeriod->getFirstDate());
        self::assertSame((int)$weekResult->nodeId, (int)$weekNode?->id);
        self::assertCount(2, $weekNode->references?->getIdsOfKind(ChronicleReference::KIND_CHRONICLE_NODE));
    }

    public function testTheOverallEntryIsWrittenFromTheAreaEntriesAndNeedsOne(): void
    {
        $dayPeriod = ChroniclePeriod::containing(ChronicleNode::INTERVAL_DAY, '2026-11-25');
        $missingResult = $this->chronicleWriterService->writeNodeAndReport(ChronicleNode::AREA_OVERALL, $dayPeriod, ChronicleNode::GENERATED_BY_CONSOLE, null, false);
        self::assertStringContainsString('write the areas first', (string)$missingResult->error);

        $this->chronicleWriterService->writeNode('SALES', $dayPeriod, ChronicleNode::GENERATED_BY_CONSOLE);
        $overallResult = $this->chronicleWriterService->writeNode(ChronicleNode::AREA_OVERALL, $dayPeriod, ChronicleNode::GENERATED_BY_CONSOLE);
        self::assertTrue($overallResult->written);
        $overallFactSheetText = end($this->chronicleWriterService->sentFactSheetTexts);
        self::assertStringContainsString('no SUPPORT entry exists for this period', $overallFactSheetText);
        self::assertStringContainsString('SALES: look at order #812', $overallFactSheetText);
        $overallNode = $this->getNodesService()->findByCoverageAsSystem(ChronicleNode::AREA_OVERALL, ChronicleNode::INTERVAL_DAY, $dayPeriod->getFirstDate());
        self::assertSame(14.0, $overallNode?->facts?->findValue('SALES.orders'));
        self::assertSame([812], $overallNode->references?->getIdsOfKind('ORDER'));
    }

    public function testAFailedAnswerStoresNothingAndIsReported(): void
    {
        $this->chronicleWriterService->answersWithoutHeadline = true;
        $dayPeriod = ChroniclePeriod::containing(ChronicleNode::INTERVAL_DAY, '2026-11-25');
        $writeResult = $this->chronicleWriterService->writeNodeAndReport('SALES', $dayPeriod, ChronicleNode::GENERATED_BY_CONSOLE, null, false);
        self::assertTrue($writeResult->hasFailed());
        self::assertStringContainsString('no headline', (string)$writeResult->error);
        self::assertNull($this->getNodesService()->findByCoverageAsSystem('SALES', ChronicleNode::INTERVAL_DAY, $dayPeriod->getFirstDate()));
    }

    public function testAnAccountReadsOnlyTheAreasItsRightsAnswer(): void
    {
        $dayPeriod = ChroniclePeriod::containing(ChronicleNode::INTERVAL_DAY, '2026-11-25');
        $this->chronicleWriterService->writeNode('SALES', $dayPeriod, ChronicleNode::GENERATED_BY_CONSOLE);
        $supportResult = $this->chronicleWriterService->writeNode('SUPPORT', $dayPeriod, ChronicleNode::GENERATED_BY_CONSOLE);
        $this->replaceService(AgentAccountRightsService::class, new ChronicleAreaReaderRightsDouble(['SUPPORT']));
        // replacing a service may hand out a fresh instance of the areas service: give it the sources again
        $this->setUpAreaSources();
        $account = new Account();
        $account->id = 7;
        AuthService::instance()->setAccount($account);
        $chronicleNodesService = $this->getNodesService();
        $readableNodes = $chronicleNodesService->findByCriteria();
        $readAreas = [];
        foreach ($readableNodes->getElements() as $readableNode) {
            $readAreas[] = $readableNode->area;
        }
        self::assertSame(['SUPPORT'], $readAreas);
        self::assertSame(1, $chronicleNodesService->countByCriteria());
        self::assertSame((int)$supportResult->nodeId, (int)$chronicleNodesService->findOrFail($supportResult->nodeId)->id);
    }

    protected function setUpAreaSources(): void
    {
        /** @var ChronicleAreasService $chronicleAreasService */
        $chronicleAreasService = DDDService::instance()->getService(ChronicleAreasService::class);
        $this->chronicleAreasService = $chronicleAreasService;
        $this->chronicleAreasService->setChronicleAreaSources([new ChronicleAreaSourceDouble('SALES'), new ChronicleAreaSourceDouble('SUPPORT', 'Tickets.')]);
    }

    protected function getNodesService(): ChronicleNodesService
    {
        /** @var ChronicleNodesService $chronicleNodesService */
        $chronicleNodesService = DDDService::instance()->getService(ChronicleNodesService::class);
        return $chronicleNodesService;
    }
}
