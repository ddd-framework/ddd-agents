<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDrivePath;
use DDD\Domain\AI\Entities\Drives\AgentFileTransferPart;
use DDD\Domain\AI\Entities\Drives\AgentFileTransferPlan;
use DDD\Domain\AI\Entities\Drives\AgentFileTransferProgress;
use DDD\Domain\AI\Entities\Drives\AgentFileTransferSlice;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Libs\Settings\AgentLimitSettings;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Domain\AI\Services\Drives\AgentFileTransferSlicesService;
use DDD\Infrastructure\Libs\Config;
use DDD\Tests\Agents\Fixtures\BackgroundCopies\RecordingContinuationBackgroundJobsService;
use DDD\Tests\Agents\Fixtures\BackgroundCopies\SlicesServiceOnRecordedJobs;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The slices of a background copy: a few files of one folder per slice (files of one name together), at most
 * `parallelTransfers` slice processes at once (measured with real processes), every result line read back, the progress
 * after every slice, and a stop that ends the running processes and leaves the rest out.
 */
class AgentFileTransferSlicesServiceTest extends UnitTestCase
{
    protected RecordingContinuationBackgroundJobsService $recordingContinuationBackgroundJobsService;

    protected SlicesServiceOnRecordedJobs $slicesServiceOnRecordedJobs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->recordingContinuationBackgroundJobsService = new RecordingContinuationBackgroundJobsService();
        $this->slicesServiceOnRecordedJobs = new SlicesServiceOnRecordedJobs($this->recordingContinuationBackgroundJobsService);
    }

    protected function tearDown(): void
    {
        Config::resetSettingOverridesForTest();
        parent::tearDown();
    }

    /** A plan of `$fileCount` files into `drivespaces/team/Plans`, the files of `$secondFolderCount` into its subfolder */
    protected function buildPlan(int $fileCount, int $secondFolderCount = 0): AgentFileTransferPlan
    {
        $targetMount = new AgentDriveMount();
        $targetMount->storeName = 'testdrive';
        $targetMount->mountName = 'team';
        $targetMount->spaceKey = 'team';
        $agentFileTransferPlan = new AgentFileTransferPlan();
        $agentFileTransferPlan->targetPath = new AgentDrivePath();
        $agentFileTransferPlan->targetPath->agentDriveMount = $targetMount;
        $agentFileTransferPlan->targetPath->pathInMount = 'Plans';
        for ($fileNumber = 1; $fileNumber <= $fileCount + $secondFolderCount; $fileNumber++) {
            $sourcePath = new AgentDrivePath();
            $sourcePath->argument = 'external/' . $fileNumber;
            $sourcePath->pathInMount = 'Folder/File' . $fileNumber . '.pdf';
            $agentFileTransferPart = new AgentFileTransferPart();
            $agentFileTransferPart->sourcePath = $sourcePath;
            $agentFileTransferPart->targetFolderPath = $fileNumber <= $fileCount ? 'Plans' : 'Plans/Old';
            $agentFileTransferPlan->parts->add($agentFileTransferPart);
        }
        return $agentFileTransferPlan;
    }

    public function testFilesAreSlicedPerFolderAndFilesOfOneNameStayTogether(): void
    {
        $agentFileTransferPlan = $this->buildPlan(10, 2);
        $sameNameSource = new AgentDrivePath();
        $sameNameSource->argument = 'external/99';
        $sameNameSource->pathInMount = 'Other/File1.pdf';
        $sameNamePart = new AgentFileTransferPart();
        $sameNamePart->sourcePath = $sameNameSource;
        $sameNamePart->targetFolderPath = 'Plans';
        $agentFileTransferPlan->parts->add($sameNamePart);

        $agentFileTransferSlices = $this->slicesServiceOnRecordedJobs->buildSlicesOfPlan(2, $agentFileTransferPlan, 4);

        $sourceArgumentsBySlice = array_map(static fn (AgentFileTransferSlice $slice): array => $slice->sourceArguments, $agentFileTransferSlices->getElements());
        self::assertContains(['external/1', 'external/99'], $sourceArgumentsBySlice, 'the two files named File1.pdf are copied by one slice, one after the other');
        foreach ($agentFileTransferSlices->getElements() as $agentFileTransferSlice) {
            self::assertSame(2, $agentFileTransferSlice->targetIndex);
            self::assertLessThanOrEqual(AgentFileTransferSlicesService::MAX_FILES_PER_SLICE, $agentFileTransferSlice->countSourceFiles());
            self::assertSame('drivespaces/team/Plans', $agentFileTransferSlice->targetArgument);
        }
        $folderPaths = array_values(array_unique(array_map(static fn (AgentFileTransferSlice $slice): string => $slice->targetFolderPath, $agentFileTransferSlices->getElements())));
        self::assertSame(['Plans', 'Plans/Old'], $folderPaths, 'one store call never mixes two folders');
        self::assertSame(13, array_sum(array_map(static fn (AgentFileTransferSlice $slice): int => $slice->countSourceFiles(), $agentFileTransferSlices->getElements())));
    }

    public function testNoMoreSliceProcessesRunAtOnceThanTheSettingAllowsAndEveryResultIsReadBack(): void
    {
        Config::overrideSettingForTest(AgentLimitSettings::COPY_FILES_PARALLEL_TRANSFERS, 2);
        $this->slicesServiceOnRecordedJobs->runsSliceProcesses = true;
        $agentFileTransferProgress = new AgentFileTransferProgress();
        $agentFileTransferProgress->requireTarget(0, 'drivespaces/team/Plans', 10);
        $agentFileTransferSlices = $this->slicesServiceOnRecordedJobs->buildSlicesOfPlan(0, $this->buildPlan(10), 2);
        self::assertGreaterThan(2, $agentFileTransferSlices->count());

        $this->slicesServiceOnRecordedJobs->runSlices(new AgentDriveStoresService(), AgentToolCallProvenance::forEvalHarness(null), $agentFileTransferSlices, $agentFileTransferProgress);

        self::assertSame(2, $this->slicesServiceOnRecordedJobs->getMostSlicesRunAtOnce(), 'two at once, never more');
        self::assertSame($agentFileTransferSlices->count(), $this->slicesServiceOnRecordedJobs->startedSliceProcessCount);
        $copiedNames = [];
        foreach ($agentFileTransferSlices->getElements() as $agentFileTransferSlice) {
            self::assertNull($agentFileTransferSlice->failureReason);
            foreach ($agentFileTransferSlice->saveResult->savedFiles->getElements() as $savedFile) {
                $copiedNames[] = $savedFile->name;
            }
        }
        sort($copiedNames);
        self::assertCount(10, $copiedNames);
        self::assertSame('10 of 10 files done (10 copied, 0 refused, 0 failed)', $this->recordingContinuationBackgroundJobsService->progressNotes[count($this->recordingContinuationBackgroundJobsService->progressNotes) - 1]);
    }

    public function testTheSettingIsBoundedToEightAtOnce(): void
    {
        Config::overrideSettingForTest(AgentLimitSettings::COPY_FILES_PARALLEL_TRANSFERS, 50);
        self::assertSame(AgentFileTransferSlicesService::MAX_PARALLEL_TRANSFERS, $this->slicesServiceOnRecordedJobs->getParallelTransfers());
        Config::overrideSettingForTest(AgentLimitSettings::COPY_FILES_PARALLEL_TRANSFERS, 0);
        self::assertSame(1, $this->slicesServiceOnRecordedJobs->getParallelTransfers());
    }

    public function testAStopEndsTheRunningSliceProcessesAndLeavesTheRestOut(): void
    {
        Config::overrideSettingForTest(AgentLimitSettings::COPY_FILES_PARALLEL_TRANSFERS, 2);
        $this->slicesServiceOnRecordedJobs->runsSliceProcesses = true;
        $this->slicesServiceOnRecordedJobs->sliceProcessMilliseconds = 5000;
        $this->slicesServiceOnRecordedJobs->stoppedAfterLooks = 2;
        $agentFileTransferProgress = new AgentFileTransferProgress();
        $agentFileTransferProgress->requireTarget(0, 'drivespaces/team/Plans', 10);
        $agentFileTransferSlices = $this->slicesServiceOnRecordedJobs->buildSlicesOfPlan(0, $this->buildPlan(10), 2);
        $startedAt = microtime(true);

        $this->slicesServiceOnRecordedJobs->runSlices(new AgentDriveStoresService(), AgentToolCallProvenance::forEvalHarness(null), $agentFileTransferSlices, $agentFileTransferProgress);

        self::assertLessThan(4.0, microtime(true) - $startedAt, 'the running processes were stopped, not waited for');
        self::assertSame(2, $this->slicesServiceOnRecordedJobs->startedSliceProcessCount, 'no slice starts after the stop');
        foreach ($agentFileTransferSlices->getElements() as $agentFileTransferSlice) {
            self::assertTrue($agentFileTransferSlice->wasSkippedByStop);
            self::assertStringStartsWith(AgentFileTransferSlicesService::SLICE_STOPPED_REASON, (string)$agentFileTransferSlice->failureReason);
        }
        self::assertStringStartsWith('10 of 10 files done (0 copied, 0 refused, 10 failed)', $this->recordingContinuationBackgroundJobsService->progressNotes[count($this->recordingContinuationBackgroundJobsService->progressNotes) - 1]);
    }

    public function testAnOutputWithoutAResultLineReadsAsNoResult(): void
    {
        self::assertNull(AgentFileTransferSlicesService::decodeSliceResultOfOutput("failed: the background job 41 does not run any more\n"));
        self::assertNull(AgentFileTransferSlicesService::decodeSliceResultOfOutput(AgentFileTransferSlicesService::SLICE_RESULT_LINE_PREFIX . 'not json'));
    }
}
