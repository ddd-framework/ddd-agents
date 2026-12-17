<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\AI;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentReservation;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentVerdict;
use DDD\Domain\AI\Entities\Drives\AgentDriveCopyOrder;
use DDD\Domain\AI\Entities\Drives\AgentDriveCopyOrders;
use DDD\Domain\AI\Entities\Drives\AgentDriveCopyTargetResult;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Libs\Settings\AgentLimitSettings;
use DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Domain\AI\Services\Drives\AgentFileTransfersService;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Infrastructure\Libs\Config;
use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveFileSaveRequestDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveFilesMcpResponseDto;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\InMemoryAgentDriveStore;
use DDD\Tests\Agents\Fixtures\BackgroundCopies\CopyFilesPackageWithRecordedJobs;
use DDD\Tests\Agents\Fixtures\BackgroundCopies\RecordingContinuationBackgroundJobsService;
use DDD\Tests\Agents\Fixtures\BackgroundCopies\SlicesServiceOnRecordedJobs;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * A large `copyFiles` goes to a background job after the owner's yes (the turn answers at once with the job, no file is
 * copied in the turn, the yes counts as used); a small one and one whose job is refused copy in the turn; the job's body
 * copies every target in slices, records its progress after every slice, names copied / refused / failed per target and
 * leaves out what a stop of the job did not reach.
 */
class AgentFilesCopyInBackgroundTest extends IntegrationTestCase
{
    protected InMemoryAgentDriveStore $inMemoryAgentDriveStore;

    protected AgentDriveStoresService $agentDriveStoresService;

    protected RecordingContinuationBackgroundJobsService $recordingContinuationBackgroundJobsService;

    protected SlicesServiceOnRecordedJobs $slicesServiceOnRecordedJobs;

    protected function setUp(): void
    {
        parent::setUp();
        if (Config::getSetting('Base.LazyLoad.defaultRepoType') === null) {
            LazyLoadRepo::setDafaultRepoType(LazyLoadRepo::DB);
        }
        $this->inMemoryAgentDriveStore = new InMemoryAgentDriveStore();
        $this->agentDriveStoresService = new AgentDriveStoresService();
        $this->agentDriveStoresService->setAgentDriveStores([$this->inMemoryAgentDriveStore]);
        $this->recordingContinuationBackgroundJobsService = new RecordingContinuationBackgroundJobsService();
        $this->slicesServiceOnRecordedJobs = new SlicesServiceOnRecordedJobs($this->recordingContinuationBackgroundJobsService);
    }

    protected function tearDown(): void
    {
        Config::resetSettingOverridesForTest();
        parent::tearDown();
    }

    /** @return string[] `$count` report paths of the own drive */
    protected function buildReportPaths(int $count, string $prefix = 'reports/Report'): array
    {
        $reportPaths = [];
        for ($reportNumber = 1; $reportNumber <= $count; $reportNumber++) {
            $reportPaths[] = $prefix . $reportNumber . '.pdf';
        }
        return $reportPaths;
    }

    /**
     * @param array<int, array{0: string[], 1: string}> $orders
     */
    protected function buildCopiesRequest(array $orders): AgentDriveFileSaveRequestDto
    {
        $saveRequestDto = new AgentDriveFileSaveRequestDto();
        $saveRequestDto->copies = new AgentDriveCopyOrders();
        foreach ($orders as [$paths, $to]) {
            $agentDriveCopyOrder = AgentDriveCopyOrder::of($paths, $to);
            $saveRequestDto->copies->add($agentDriveCopyOrder);
        }
        return $saveRequestDto;
    }

    protected function copy(AgentDriveFileSaveRequestDto $saveRequestDto, OwnerConsentsService $ownerConsentsService, ?AgentToolCallProvenance $callProvenance = null): AgentDriveFilesMcpResponseDto
    {
        return (new CopyFilesPackageWithRecordedJobs($this->recordingContinuationBackgroundJobsService, $this->slicesServiceOnRecordedJobs))->copyFiles(
            $saveRequestDto,
            $this->agentDriveStoresService,
            new AgentFileTransfersService(),
            $ownerConsentsService,
            $callProvenance ?? AgentToolCallProvenance::forEvalHarness(null)
        );
    }

    public function testALargeCopyIntoSeveralTargetsGoesToOneBackgroundJobAfterTheYesAndCopiesNothingInTheTurn(): void
    {
        $this->inMemoryAgentDriveStore->libraryMode = AgentDriveMount::MODE_WRITE_WITH_CONSENT;
        $ownerConsentsService = $this->createMock(OwnerConsentsService::class);
        $ownerConsentsService->expects(self::once())->method('reserveOwnerConsentForStep')
            ->willReturnCallback(static fn ($callProvenance, OwnerConsentRequest $request): OwnerConsentReservation => OwnerConsentReservation::ungated($request, OwnerConsentVerdict::ungated()));
        $ownerConsentsService->expects(self::once())->method('markConsentUsed');
        $ownerConsentsService->expects(self::never())->method('releaseConsent');

        $saveResponse = $this->copy($this->buildCopiesRequest([
            [$this->buildReportPaths(4), 'projects/offer'],
            [$this->buildReportPaths(3, 'reports/Plan'), 'drivespaces/library/Plans'],
        ]), $ownerConsentsService);

        self::assertSame([], $this->inMemoryAgentDriveStore->savedLines, 'the turn copies nothing: the job does');
        self::assertCount(1, $this->recordingContinuationBackgroundJobsService->continuationArguments, 'one job for every target');
        self::assertSame(AgentFilesMCPPackage::class, get_parent_class($this->recordingContinuationBackgroundJobsService->continuationPackageClasses[0]) ?: $this->recordingContinuationBackgroundJobsService->continuationPackageClasses[0]);
        self::assertSame(1800, $this->recordingContinuationBackgroundJobsService->continuationLimitSeconds[0]);
        $handedOverCopies = $this->recordingContinuationBackgroundJobsService->continuationArguments[0]['copies'];
        self::assertSame(['projects/offer', 'drivespaces/library/Plans'], array_column($handedOverCopies, 'to'));
        self::assertSame([AgentDriveCopyTargetResult::STATUS_IN_BACKGROUND, AgentDriveCopyTargetResult::STATUS_IN_BACKGROUND], array_map(static fn (AgentDriveCopyTargetResult $result): string => $result->status, $saveResponse->targets->getElements()));
        self::assertStringContainsString('2 target(s) with 7 file(s) are copied in the background: Still running in the background as job #41 (limit 1800 s).', (string)$saveResponse->note);
        self::assertStringContainsString('Its full result follows the notification as a tool result of this same tool.', (string)$saveResponse->note);
    }

    public function testALargeCopyIntoOneTargetAnswersWithTheJobAtOnce(): void
    {
        $saveRequestDto = new AgentDriveFileSaveRequestDto();
        $saveRequestDto->paths = $this->buildReportPaths(6);
        $saveRequestDto->to = 'projects/offer';

        $saveResponse = $this->copy($saveRequestDto, $this->createMock(OwnerConsentsService::class));

        self::assertSame([], $this->inMemoryAgentDriveStore->savedLines);
        self::assertSame([['paths' => $this->buildReportPaths(6), 'to' => 'projects/offer']], $this->recordingContinuationBackgroundJobsService->continuationArguments[0]['copies']);
        self::assertSame(AgentDriveCopyTargetResult::STATUS_IN_BACKGROUND, $saveResponse->targets?->first()?->status);
        self::assertStringStartsWith('Copying 6 file(s) into 1 target(s) in the background, several at once;', (string)$saveResponse->note);
    }

    public function testASmallCopyAndACopyWhoseJobIsRefusedStayInTheTurn(): void
    {
        $saveRequestDto = new AgentDriveFileSaveRequestDto();
        $saveRequestDto->paths = $this->buildReportPaths(5);
        $saveRequestDto->to = 'projects/offer';
        $this->copy($saveRequestDto, $this->createMock(OwnerConsentsService::class));
        self::assertCount(5, $this->inMemoryAgentDriveStore->savedLines, 'five files: at the setting, not above it');
        self::assertSame([], $this->recordingContinuationBackgroundJobsService->continuationArguments);

        $this->recordingContinuationBackgroundJobsService->admitsContinuation = false;
        $saveRequestDto->paths = $this->buildReportPaths(9, 'reports/Other');
        $this->copy($saveRequestDto, $this->createMock(OwnerConsentsService::class));
        self::assertCount(14, $this->inMemoryAgentDriveStore->savedLines, 'no job could start: the turn copies as before');

        Config::overrideSettingForTest(AgentLimitSettings::COPY_FILES_BACKGROUND_ABOVE_ITEMS, 0);
        $this->recordingContinuationBackgroundJobsService->admitsContinuation = true;
        $saveRequestDto->paths = $this->buildReportPaths(9, 'reports/Third');
        $this->copy($saveRequestDto, $this->createMock(OwnerConsentsService::class));
        self::assertCount(23, $this->inMemoryAgentDriveStore->savedLines, 'the setting 0 switches the background off');
    }

    public function testTheJobCopiesEveryTargetInSlicesAndRecordsItsProgressAfterEachSlice(): void
    {
        $callProvenance = AgentToolCallProvenance::forEvalHarness(null);
        $callProvenance->isBackgroundContinuationOfTurnCall = true;
        $this->inMemoryAgentDriveStore->partnersMode = AgentDriveMount::MODE_READ_ONLY;
        $ownerConsentsService = $this->createMock(OwnerConsentsService::class);
        $ownerConsentsService->expects(self::never())->method('reserveOwnerConsentForStep');
        $ownerConsentsService->expects(self::never())->method('requireOwnerConsentForStep');

        $saveResponse = $this->copy($this->buildCopiesRequest([
            [$this->buildReportPaths(7), 'projects/offer'],
            [['reports/Plan.md'], 'drivespaces/partners/Plans'],
        ]), $ownerConsentsService, $callProvenance);

        self::assertCount(7, $this->inMemoryAgentDriveStore->savedLines, 'every file of the writable target, never asked again');
        $targetResults = $saveResponse->targets->getElements();
        self::assertSame(AgentDriveCopyTargetResult::STATUS_COPIED, $targetResults[0]->status);
        self::assertSame(7, $targetResults[0]->copiedCount);
        self::assertSame(AgentDriveCopyTargetResult::STATUS_REFUSED, $targetResults[1]->status, 'a read-only target is refused with its reason, the other target is copied');
        $progressNotes = $this->recordingContinuationBackgroundJobsService->progressNotes;
        self::assertSame('0 of 7 files done (0 copied, 0 refused, 0 failed)', $progressNotes[0]);
        self::assertGreaterThanOrEqual(3, count($progressNotes), 'a note before the copy and one after every slice');
        self::assertSame('7 of 7 files done (7 copied, 0 refused, 0 failed)', $progressNotes[count($progressNotes) - 1]);
        self::assertStringStartsWith('Background copy: 7 file(s) copied in 2 target(s): 1 copied, 0 with nothing copied, 1 refused, 0 failed.', (string)$saveResponse->note);
    }

    public function testAStopOfTheJobLeavesTheFilesItDidNotReachOutAndSaysSo(): void
    {
        $callProvenance = AgentToolCallProvenance::forEvalHarness(null);
        $callProvenance->isBackgroundContinuationOfTurnCall = true;
        // the stop is read after the note before the copy and the note of the first slice
        $this->recordingContinuationBackgroundJobsService->stoppedAfterProgressNotes = 2;

        $saveResponse = $this->copy($this->buildCopiesRequest([[$this->buildReportPaths(9), 'projects/offer']]), $this->createMock(OwnerConsentsService::class), $callProvenance);

        $copiedCount = count($this->inMemoryAgentDriveStore->savedLines);
        self::assertGreaterThan(0, $copiedCount);
        self::assertLessThan(9, $copiedCount, 'the stop ends the copy: no slice starts after it');
        $targetResult = $saveResponse->targets->first();
        self::assertSame(AgentDriveCopyTargetResult::STATUS_COPIED, $targetResult->status);
        self::assertStringContainsString('not copied: the background job was stopped', implode("\n", $targetResult->refusedLines));
        self::assertStringContainsString('It was stopped; what is listed below arrived, the rest did not.', (string)$saveResponse->note);
        self::assertStringContainsString(sprintf('9 of 9 files done (%d copied, 0 refused, %d failed)', $copiedCount, 9 - $copiedCount), $this->recordingContinuationBackgroundJobsService->progressNotes[count($this->recordingContinuationBackgroundJobsService->progressNotes) - 1]);
    }
}
