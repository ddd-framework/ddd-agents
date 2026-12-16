<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFile;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindRequest;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindResult;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveMounts;
use DDD\Domain\AI\Entities\Drives\AgentDriveMountSearch;
use DDD\Domain\AI\Entities\Drives\AgentDriveMountSearches;
use DDD\Domain\AI\Entities\Drives\AgentDriveSkippedPlace;
use DDD\Domain\AI\Services\Drives\AgentDriveFileFinder;
use DDD\Domain\AI\Services\Drives\AgentDriveFindService;
use DDD\Domain\AI\Services\Drives\AgentDriveMountSearchLoader;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Libs\Config;
use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;
use DDD\Tests\Agents\Support\Drives\ContinuationGroupingDriveMountSearchLoader;
use DDD\Tests\Agents\Support\Drives\GroupedRecordingDriveMountSearchLoader;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * `findFiles` over several mounts runs them side by side (the prepared requests through Argus, the rest in this
 * process) under one deadline and merges in mount order; one mount is asked directly. Also the source and space
 * selection and the own drive named by its title.
 */
class AgentDriveFindSideBySideTest extends UnitTestCase
{
    /** @var resource|null The test server process (php -S) */
    protected static mixed $testServerProcess = null;

    protected static int $testServerPort = 0;

    protected function tearDown(): void
    {
        Config::resetSettingOverridesForTest();
        parent::tearDown();
    }

    public static function tearDownAfterClass(): void
    {
        static::stopTestServer();
        parent::tearDownAfterClass();
    }

    /** Stops the test server with its workers (PHP_CLI_SERVER_WORKERS forks children that outlive a stopped parent) */
    public static function stopTestServer(): void
    {
        if (!is_resource(static::$testServerProcess)) {
            return;
        }
        $serverProcessId = (int)(proc_get_status(static::$testServerProcess)['pid'] ?? 0);
        if ($serverProcessId > 0) {
            exec('pkill -TERM -P ' . $serverProcessId . ' 2>/dev/null');
        }
        proc_terminate(static::$testServerProcess);
        proc_close(static::$testServerProcess);
        static::$testServerProcess = null;
    }

    public function testOneMountIsAskedDirectlyWithoutLoaderAndWithoutDeadline(): void
    {
        $recordingFinder = new RecordingDriveFileFinder(['own' => 2]);
        $recordingLoader = new RecordingDriveMountSearchLoader(null);
        $agentDriveStoresService = $this->buildStoresService($recordingFinder, $recordingLoader);

        $agentDriveFindAnswer = (new AgentDriveFindService())->findAcrossMounts($agentDriveStoresService, AgentToolCallProvenance::forEvalHarness(null), $this->buildMounts(['own']), $this->buildRequest(20), null);

        self::assertSame(2, $agentDriveFindAnswer->hitCount);
        self::assertSame(0, $recordingLoader->builtSearchCount, 'one mount: a plain direct call, no Argus layer');
        self::assertSame([null], $recordingFinder->searchDeadlinesHr, 'one mount has no deadline');
    }

    public function testSeveralMountsRunSideBySideAndMergeInMountOrderWithinTheLimit(): void
    {
        $recordingFinder = new RecordingDriveFileFinder(['own' => 3, 'vertrieb' => 3]);
        $recordingLoader = new RecordingDriveMountSearchLoader(null);
        $agentDriveStoresService = $this->buildStoresService($recordingFinder, $recordingLoader);
        $agentDriveFindService = new AgentDriveFindService();

        $firstPage = $agentDriveFindService->findAcrossMounts($agentDriveStoresService, AgentToolCallProvenance::forEvalHarness(null), $this->buildMounts(['own', 'vertrieb']), $this->buildRequest(4), null);

        self::assertSame(2, $recordingLoader->builtSearchCount, 'several mounts: every mount is offered to its loader');
        self::assertSame([4, 4], $recordingFinder->askedLimits, 'side by side every mount is asked for the whole limit');
        self::assertNotContains(null, $recordingFinder->searchDeadlinesHr, 'side by side every mount gets the deadline');
        self::assertSame(['### place own', '- own/plan-0.md · drive/0', '- own/plan-1.md · drive/1', '- own/plan-2.md · drive/2', '### place vertrieb', '- vertrieb/plan-0.md · drive/0'], array_slice($firstPage->lines, 1), 'our drive is one place: mount order, cut at the limit');
        self::assertNotNull($firstPage->continuation);

        $hitLines = array_values(array_filter($firstPage->lines, static fn (string $line): bool => str_starts_with($line, '- ')));
        $continuation = $firstPage->continuation;
        for ($page = 0; $continuation !== null && $page < 5; $page++) {
            $nextPage = $agentDriveFindService->findAcrossMounts($agentDriveStoresService, AgentToolCallProvenance::forEvalHarness(null), $this->buildMounts(['own', 'vertrieb']), $this->buildRequest(4), $continuation);
            array_push($hitLines, ...array_values(array_filter($nextPage->lines, static fn (string $line): bool => str_starts_with($line, '- '))));
            $continuation = $nextPage->continuation;
        }
        self::assertNull($continuation);
        self::assertCount(6, $hitLines);
        self::assertCount(6, array_unique($hitLines), 'a place cut inside its page goes on behind its last shown hit: none twice, none lost');
    }

    public function testAMountNotReachedBeforeTheDeadlineIsNamedAndTheOthersReturn(): void
    {
        Config::overrideSettingForTest(AgentDriveFindService::SETTING_MOUNT_DEADLINE_SECONDS, 0.05);
        $recordingFinder = new RecordingDriveFileFinder(['own' => 1, 'gdrive' => 1]);
        $recordingFinder->sleepMillisecondsByMount = ['own' => 120];
        $agentDriveStoresService = $this->buildStoresService($recordingFinder, null);

        $agentDriveFindAnswer = (new AgentDriveFindService())->findAcrossMounts($agentDriveStoresService, AgentToolCallProvenance::forEvalHarness(null), $this->buildMounts(['own', 'gdrive']), $this->buildRequest(20), null);

        self::assertSame(1, $agentDriveFindAnswer->hitCount, 'the hits of the mount that answered return');
        self::assertContains('drivespaces/gdrive (gdrive): not searched within 0.1 s.', $agentDriveFindAnswer->notes);
        self::assertSame(AgentDriveSkippedPlace::REASON_KIND_TIMED_OUT, $agentDriveFindAnswer->skippedPlaces->first()->reasonKind);
        self::assertContains(AgentDriveFindService::DEADLINE_GUIDANCE_LINE, $agentDriveFindAnswer->guidanceLines);
        self::assertNull($agentDriveFindAnswer->continuation, 'two places: no combined continuation');
        $timedOutSet = $agentDriveFindAnswer->resultSets->findByPlaceKey('drivespaces/gdrive');
        self::assertTrue($timedOutSet->isTimedOut(), 'the late place is named as a set of its own');
        self::assertNotNull($timedOutSet->continuation, 'the place left out is asked again with its own continuation');
        self::assertFalse($agentDriveFindAnswer->resultSets->findByPlaceKey('own')->hasMore, 'the place that answered stands');
    }

    public function testAPlaceCutAtItsDeadlineIsNamedWithItsHits(): void
    {
        $recordingFinder = new RecordingDriveFileFinder(['own' => 1, 'gdrive' => 2]);
        $recordingFinder->cutByDeadlineMounts = ['gdrive'];
        $agentDriveStoresService = $this->buildStoresService($recordingFinder, null);

        $agentDriveFindAnswer = (new AgentDriveFindService())->findAcrossMounts($agentDriveStoresService, AgentToolCallProvenance::forEvalHarness(null), $this->buildMounts(['own', 'gdrive']), $this->buildRequest(20), null);

        self::assertSame(3, $agentDriveFindAnswer->hitCount);
        self::assertContains(sprintf(AgentDriveFindService::CUT_BY_DEADLINE_NOTE, 'drivespaces/gdrive (gdrive)', '8'), $agentDriveFindAnswer->notes);
    }

    public function testThePreparedRequestsGoThroughArgusSideBySideAndALateOneIsNamed(): void
    {
        $port = static::startTestServer();
        Config::overrideSettingForTest(AgentDriveFindService::SETTING_MOUNT_DEADLINE_SECONDS, 1.5);
        $recordingFinder = new RecordingDriveFileFinder(['own' => 0, 'vertrieb' => 0, 'slow' => 0]);
        $recordingLoader = new RecordingDriveMountSearchLoader('http://127.0.0.1:' . $port . '/');
        $recordingLoader->sleepMillisecondsByMount = ['own' => 600, 'vertrieb' => 600, 'slow' => 5000];
        $agentDriveStoresService = $this->buildStoresService($recordingFinder, $recordingLoader);

        $startedAt = hrtime(true);
        $agentDriveFindAnswer = (new AgentDriveFindService())->findAcrossMounts($agentDriveStoresService, AgentToolCallProvenance::forEvalHarness(null), $this->buildMounts(['own', 'vertrieb', 'slow']), $this->buildRequest(20), null);
        $elapsedSeconds = (hrtime(true) - $startedAt) / 1e9;

        self::assertSame([], $recordingFinder->askedLimits, 'no mount ran in this process');
        self::assertSame(['own', 'vertrieb'], $recordingLoader->completedMounts);
        self::assertSame(1, $recordingLoader->acceptedAnswerBatches, 'the loader sees its answers once, before the completions');
        self::assertSame('Bearer test-credential', $recordingLoader->seenAuthorizationByMount['own'] ?? null, 'the request goes out with its own headers');
        self::assertSame(4, $agentDriveFindAnswer->hitCount);
        self::assertSame('### place own', $agentDriveFindAnswer->lines[1], 'mount order kept');
        self::assertContains('drivespaces/slow (slow): not searched within 1.5 s.', $agentDriveFindAnswer->notes);
        self::assertLessThan(3.0, $elapsedSeconds, 'side by side: about the deadline, not the sum of the mounts');
    }

    public function testTheFirstPageOfManyMountsOfOneStoreIsOneGroupedRequest(): void
    {
        $port = static::startTestServer();
        $mountNames = ['own'];
        for ($spaceNumber = 1; $spaceNumber <= 35; $spaceNumber++) {
            $mountNames[] = 'space-' . $spaceNumber;
        }
        $groupedLoader = new GroupedRecordingDriveMountSearchLoader('http://127.0.0.1:' . $port . '/');
        $groupedLoader->sleepMilliseconds = 200;
        $agentDriveStoresService = new AgentDriveStoresService();
        $agentDriveStoresService->setAgentDriveFileFinders([new RecordingDriveFileFinder([])]);
        $agentDriveStoresService->setAgentDriveMountSearchLoaders([$groupedLoader]);

        $startedAt = hrtime(true);
        $agentDriveFindAnswer = (new AgentDriveFindService())->findAcrossMounts($agentDriveStoresService, AgentToolCallProvenance::forEvalHarness(null), $this->buildMounts($mountNames), $this->buildRequest(100), null);
        $elapsedSeconds = (hrtime(true) - $startedAt) / 1e9;
        fwrite(STDERR, sprintf("\n[findFiles grouped] 36 mounts, one request: %.2f s\n", $elapsedSeconds));

        self::assertSame(1, $groupedLoader->builtGroupCount, 'one request for the 36 mounts');
        self::assertSame(0, $groupedLoader->builtSearchCount, 'no request per mount');
        self::assertCount(36, $groupedLoader->groupedSpaceKeys);
        self::assertCount(36, $groupedLoader->completedMounts, 'every mount is completed from the one answer');
        self::assertSame(36, $agentDriveFindAnswer->searchedPlaces->count(), 'every place keeps its name and hits');
        self::assertSame(36, $agentDriveFindAnswer->hitCount);
    }

    public function testAContinuedPageGoesPerMount(): void
    {
        $port = static::startTestServer();
        $groupedLoader = new GroupedRecordingDriveMountSearchLoader('http://127.0.0.1:' . $port . '/');
        $agentDriveStoresService = new AgentDriveStoresService();
        $agentDriveStoresService->setAgentDriveFileFinders([new RecordingDriveFileFinder([])]);
        $agentDriveStoresService->setAgentDriveMountSearchLoaders([$groupedLoader]);
        $agentDriveMounts = $this->buildMounts(['space-1', 'space-2']);
        $continuationByMountKey = [];
        foreach ($agentDriveMounts->getElements() as $agentDriveMount) {
            $continuationByMountKey[$agentDriveMount->uniqueKey()] = '5';
        }

        (new AgentDriveFindService())->findAcrossMounts($agentDriveStoresService, AgentToolCallProvenance::forEvalHarness(null), $agentDriveMounts, $this->buildRequest(20), AgentDriveFindService::encodeContinuation($continuationByMountKey));

        self::assertSame(0, $groupedLoader->builtGroupCount, 'only first pages are grouped');
        self::assertSame(2, $groupedLoader->builtSearchCount);
    }

    public function testAContinuedPageOfAGroupIsOneRequestWhenTheLoaderGroupsItsContinuation(): void
    {
        $port = static::startTestServer();
        $groupedLoader = new ContinuationGroupingDriveMountSearchLoader('http://127.0.0.1:' . $port . '/');
        $agentDriveStoresService = new AgentDriveStoresService();
        $agentDriveStoresService->setAgentDriveFileFinders([new RecordingDriveFileFinder([])]);
        $agentDriveStoresService->setAgentDriveMountSearchLoaders([$groupedLoader]);
        $agentDriveMounts = $this->buildMounts(['space-1', 'space-2', 'space-3', 'space-4']);
        $continuationByMountKey = [];
        foreach ($agentDriveMounts->getElements() as $agentDriveMount) {
            // the grouped page gave three mounts the same continuation; the fourth goes on from a page of its own
            $continuationByMountKey[$agentDriveMount->uniqueKey()] = $agentDriveMount->spaceKey === 'space-4' ? '5' : 'x20';
        }

        $agentDriveFindAnswer = (new AgentDriveFindService())->findAcrossMounts($agentDriveStoresService, AgentToolCallProvenance::forEvalHarness(null), $agentDriveMounts, $this->buildRequest(20), AgentDriveFindService::encodeContinuation($continuationByMountKey));

        self::assertSame(1, $groupedLoader->builtGroupCount, 'the three mounts of the continued group: one request');
        self::assertSame(['space-1', 'space-2', 'space-3'], $groupedLoader->groupedSpaceKeys);
        self::assertSame('x20', $groupedLoader->lastGroupedRequest?->continuation, 'the group asks its continuation');
        self::assertSame(1, $groupedLoader->builtSearchCount, 'the mount with a continuation of its own goes alone');
        self::assertSame(4, $agentDriveFindAnswer->searchedPlaces->count());
    }

    public function testTheStagesOfASearchThroughArgusAddUpToTheSearch(): void
    {
        $port = static::startTestServer();
        $groupedLoader = new GroupedRecordingDriveMountSearchLoader('http://127.0.0.1:' . $port . '/');
        $groupedLoader->sleepMilliseconds = 150;
        $agentDriveStoresService = new AgentDriveStoresService();
        $agentDriveStoresService->setAgentDriveFileFinders([new RecordingDriveFileFinder([])]);
        $agentDriveStoresService->setAgentDriveMountSearchLoaders([$groupedLoader]);

        $agentDriveFindAnswer = (new AgentDriveFindService())->findAcrossMounts($agentDriveStoresService, AgentToolCallProvenance::forEvalHarness(null), $this->buildMounts(['own', 'space-1', 'space-2']), $this->buildRequest(20), null);

        $millisecondsByStage = [];
        foreach (explode(', ', (string)$agentDriveFindAnswer->searchTimings) as $searchTiming) {
            [$stageName, $duration] = explode(';dur=', $searchTiming);
            $millisecondsByStage[$stageName] = (int)$duration;
        }
        self::assertSame(['prepare', 'send', 'inProcess', 'wait', 'answers', 'complete', 'merge', 'shortContinuations'], array_keys($millisecondsByStage), (string)$agentDriveFindAnswer->searchTimings);
        self::assertGreaterThanOrEqual(100, $millisecondsByStage['send'] + $millisecondsByStage['wait'], 'the time the grouped request travels is named');
        self::assertEqualsWithDelta($agentDriveFindAnswer->durationMilliseconds, array_sum($millisecondsByStage), 5, 'the stages add up to the search');
    }

    public function testSourcesAndSpacesSelectTheMounts(): void
    {
        $agentDriveStoresService = $this->buildStoresService(new RecordingDriveFileFinder([]), null);
        $agentDriveMounts = $this->buildMounts(['own', 'vertrieb', 'gdrive']);
        $agentDriveFindService = new AgentDriveFindService();
        $mountNames = static fn (AgentDriveMounts $agentDriveMounts): array => array_map(static fn (AgentDriveMount $agentDriveMount): string => $agentDriveMount->spaceKey, array_values($agentDriveMounts->getElements()));

        self::assertSame(['own', 'vertrieb', 'gdrive'], $mountNames($agentDriveFindService->findMountsOfSources($agentDriveStoresService, $agentDriveMounts, [], [])), 'default: all');
        self::assertSame(['own', 'vertrieb'], $mountNames($agentDriveFindService->findMountsOfSources($agentDriveStoresService, $agentDriveMounts, ['own'], [])), 'own: no connected drive');
        self::assertSame(['gdrive'], $mountNames($agentDriveFindService->findMountsOfSources($agentDriveStoresService, $agentDriveMounts, ['drivespaces/gdrive'], [])));
        self::assertSame(['vertrieb'], $mountNames($agentDriveFindService->findMountsOfSources($agentDriveStoresService, $agentDriveMounts, [], ['vertrieb'])), 'spaces alone: only those spaces');
        self::assertSame(['own', 'gdrive'], $mountNames($agentDriveFindService->findMountsOfSources($agentDriveStoresService, $agentDriveMounts, ['own', 'drivespaces/gdrive'], ['own'])));
        self::assertSame(['own'], $mountNames($agentDriveFindService->findMountsOfSources($agentDriveStoresService, $agentDriveMounts, ['Team Docs'], [])), 'the own drive by its title');

        Config::overrideSettingForTest(AgentDriveFindService::SETTING_DEFAULT_SOURCES, 'own');
        self::assertSame(['own', 'vertrieb'], $mountNames($agentDriveFindService->findMountsOfSources($agentDriveStoresService, $agentDriveMounts, [], [])), 'the host default');
    }

    public function testAFolderAsSourceIsRefused(): void
    {
        $agentDriveStoresService = $this->buildStoresService(new RecordingDriveFileFinder([]), null);
        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('put a folder into `in`');
        (new AgentDriveFindService())->findMountsOfSources($agentDriveStoresService, $this->buildMounts(['own', 'vertrieb']), ['drivespaces/vertrieb/Reports'], []);
    }

    public function testInAcceptsTheOwnDrivesTitle(): void
    {
        $agentDriveMounts = $this->buildMounts(['own', 'vertrieb']);
        $ownDrive = $agentDriveMounts->findOwnDrive();

        self::assertTrue(AgentFilesMCPPackage::isOwnDriveTitleArgument('Team Docs', $ownDrive, $agentDriveMounts));
        self::assertTrue(AgentFilesMCPPackage::isOwnDriveTitleArgument('team docs', $ownDrive, $agentDriveMounts));
        self::assertFalse(AgentFilesMCPPackage::isOwnDriveTitleArgument('Reports', $ownDrive, $agentDriveMounts));
        self::assertFalse(AgentFilesMCPPackage::isOwnDriveTitleArgument('Team Docs/Reports', $ownDrive, $agentDriveMounts));
    }

    protected function buildRequest(int $limit): AgentDriveFindRequest
    {
        $agentDriveFindRequest = new AgentDriveFindRequest();
        $agentDriveFindRequest->query = 'plan';
        $agentDriveFindRequest->limit = $limit;
        return $agentDriveFindRequest;
    }

    /** @param string[] $mountNames `own` is the own drive (title "Acme · Team Docs"), `gdrive` a connected drive */
    protected function buildMounts(array $mountNames): AgentDriveMounts
    {
        $agentDriveMounts = new AgentDriveMounts();
        foreach ($mountNames as $mountName) {
            $agentDriveMount = new AgentDriveMount();
            $agentDriveMount->storeName = 'memory';
            $agentDriveMount->mountName = $mountName === 'own' ? '' : $mountName;
            $agentDriveMount->spaceKey = $mountName;
            $agentDriveMount->title = $mountName === 'own' ? 'Acme · Team Docs' : $mountName;
            $agentDriveMount->isOwnDrive = $mountName === 'own';
            $agentDriveMount->isConnectedDrive = $mountName === 'gdrive';
            $agentDriveMounts->add($agentDriveMount);
        }
        return $agentDriveMounts;
    }

    protected function buildStoresService(RecordingDriveFileFinder $recordingDriveFileFinder, ?RecordingDriveMountSearchLoader $recordingDriveMountSearchLoader): AgentDriveStoresService
    {
        $agentDriveStoresService = new AgentDriveStoresService();
        $agentDriveStoresService->setAgentDriveFileFinders([$recordingDriveFileFinder]);
        $agentDriveStoresService->setAgentDriveMountSearchLoaders($recordingDriveMountSearchLoader !== null ? [$recordingDriveMountSearchLoader] : []);
        return $agentDriveStoresService;
    }

    /** The port of a `php -S` test server answering {@see tests/Fixtures/DriveMountSearch/mount-search-router.php} */
    public static function startTestServer(): int
    {
        if (is_resource(static::$testServerProcess)) {
            return static::$testServerPort;
        }
        $probeSocket = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int)substr((string)stream_socket_get_name($probeSocket, false), strrpos((string)stream_socket_get_name($probeSocket, false), ':') + 1);
        fclose($probeSocket);
        $routerFile = dirname(__DIR__, 4) . '/Fixtures/DriveMountSearch/mount-search-router.php';
        static::$testServerProcess = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $port, $routerFile],
            [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            null,
            ['PHP_CLI_SERVER_WORKERS' => '4']
        );
        for ($attempt = 0; $attempt < 50; $attempt++) {
            $connection = @fsockopen('127.0.0.1', $port, $errorCode, $errorMessage, 0.1);
            if ($connection !== false) {
                fclose($connection);
                break;
            }
            usleep(50_000);
        }
        static::$testServerPort = $port;
        // a fatal error or an abort skips tearDownAfterClass()
        register_shutdown_function(static fn () => static::stopTestServer());
        return $port;
    }
}

/** A finder that answers `hitCount` hits per mount (offset continuation) and records what it was asked */
class RecordingDriveFileFinder implements AgentDriveFileFinder
{
    /** @var int[] */
    public array $askedLimits = [];

    /** @var array<int, int|null> */
    public array $searchDeadlinesHr = [];

    /** @var array<string, int> */
    public array $sleepMillisecondsByMount = [];

    /** @var string[] */
    public array $cutByDeadlineMounts = [];

    /** @param array<string, int> $hitCountsByMount */
    public function __construct(public array $hitCountsByMount)
    {
    }

    public function getStoreName(): string
    {
        return 'memory';
    }

    public function searchesMount(AgentDriveMount $agentDriveMount): bool
    {
        return true;
    }

    public function findFiles(AgentToolCallProvenance $callProvenance, AgentDriveMount $agentDriveMount, AgentDriveFindRequest $agentDriveFindRequest): AgentDriveFindResult
    {
        $mountKeyName = $agentDriveMount->spaceKey;
        $this->askedLimits[] = $agentDriveFindRequest->limit;
        $this->searchDeadlinesHr[] = $agentDriveFindRequest->searchDeadlineHr;
        if (isset($this->sleepMillisecondsByMount[$mountKeyName])) {
            usleep($this->sleepMillisecondsByMount[$mountKeyName] * 1000);
        }
        $agentDriveFindResult = new AgentDriveFindResult();
        $agentDriveFindResult->placeLine = 'place ' . $mountKeyName;
        $offset = (int)($agentDriveFindRequest->continuation ?? 0);
        $hitCount = $this->hitCountsByMount[$mountKeyName] ?? 0;
        for ($hitIndex = $offset; $hitIndex < min($hitCount, $offset + $agentDriveFindRequest->limit); $hitIndex++) {
            $agentDriveFile = new AgentDriveFile();
            $agentDriveFile->path = $mountKeyName . '/plan-' . $hitIndex . '.md';
            $agentDriveFile->reference = 'drive/' . $hitIndex;
            $agentDriveFindResult->agentDriveFiles->add($agentDriveFile);
        }
        if ($offset + $agentDriveFindRequest->limit < $hitCount) {
            $agentDriveFindResult->continuation = (string)($offset + $agentDriveFindRequest->limit);
        }
        $agentDriveFindResult->isCutByDeadline = in_array($mountKeyName, $this->cutByDeadlineMounts, true);
        return $agentDriveFindResult;
    }
}

/** A loader that prepares a GET to the test server per mount (null base URL: no prepared request) and reads its answer */
class RecordingDriveMountSearchLoader implements AgentDriveMountSearchLoader
{
    public int $builtSearchCount = 0;

    public int $acceptedAnswerBatches = 0;

    /** @var string[] */
    public array $completedMounts = [];

    /** @var array<string, int> */
    public array $sleepMillisecondsByMount = [];

    /** @var array<string, string> */
    public array $seenAuthorizationByMount = [];

    public function __construct(public ?string $baseUrl)
    {
    }

    public function getStoreName(): string
    {
        return 'memory';
    }

    public function buildMountSearch(AgentToolCallProvenance $callProvenance, AgentDriveMount $agentDriveMount, AgentDriveFindRequest $agentDriveFindRequest): ?AgentDriveMountSearch
    {
        $this->builtSearchCount++;
        if ($this->baseUrl === null) {
            return null;
        }
        $agentDriveMountSearch = new AgentDriveMountSearch();
        $agentDriveMountSearch->requestUrl = $this->baseUrl . '?' . http_build_query(['mount' => $agentDriveMount->spaceKey, 'hitCount' => 2, 'sleepMs' => $this->sleepMillisecondsByMount[$agentDriveMount->spaceKey] ?? 0]);
        $agentDriveMountSearch->requestHeaders = ['Authorization' => 'Bearer test-credential', 'Accept' => 'application/json'];
        $agentDriveMountSearch->timeoutSeconds = 10;
        return $agentDriveMountSearch;
    }

    public function acceptMountSearchAnswers(AgentToolCallProvenance $callProvenance, AgentDriveMountSearches $agentDriveMountSearches): void
    {
        $this->acceptedAnswerBatches++;
    }

    public function completeMountSearch(AgentToolCallProvenance $callProvenance, AgentDriveMount $agentDriveMount, AgentDriveFindRequest $agentDriveFindRequest, AgentDriveMountSearch $agentDriveMountSearch): AgentDriveFindResult
    {
        $this->completedMounts[] = $agentDriveMount->spaceKey;
        $answer = json_decode((string)$agentDriveMountSearch->responseBody, true);
        $this->seenAuthorizationByMount[$agentDriveMount->spaceKey] = (string)($answer['authorization'] ?? '');
        $agentDriveFindResult = new AgentDriveFindResult();
        $agentDriveFindResult->placeLine = 'place ' . $agentDriveMount->spaceKey;
        for ($hitIndex = 0; $hitIndex < (int)($answer['hitCount'] ?? 0); $hitIndex++) {
            $agentDriveFile = new AgentDriveFile();
            $agentDriveFile->path = $agentDriveMount->spaceKey . '/hit-' . $hitIndex . '.md';
            $agentDriveFile->reference = 'drive/' . $hitIndex;
            $agentDriveFindResult->agentDriveFiles->add($agentDriveFile);
        }
        return $agentDriveFindResult;
    }
}
