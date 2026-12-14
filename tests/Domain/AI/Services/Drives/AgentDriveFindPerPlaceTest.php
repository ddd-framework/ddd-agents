<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindAnswer;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindRequest;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindResultSet;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveMounts;
use DDD\Domain\AI\Services\Drives\AgentDriveFindService;
use DDD\Domain\AI\Services\Drives\AgentDriveParallelSearchesService;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Infrastructure\Base\DateTime\Date;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\Drives\GroupedRecordingDriveMountSearchLoader;
use DDD\Tests\Agents\Support\Drives\InMemoryContinuationAgentDriveFindService;
use DDD\Tests\Agents\Support\Drives\RoundTripDriveFileFinder;
use DDD\Tests\Agents\Support\UnitTestCase;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Utils as GuzzleUtils;

/**
 * `findFiles` place by place: our drive (every space of ours, one grouped request) and three connected roots (one
 * request each) are four independent result sets. Their first pages go out side by side under the deadline, each
 * place pages on its own (the continuation of one set never changes another), a place that misses the deadline is
 * named while the others stand. Also the host's acceptance cases: three Google roots by the alias `google` with kinds
 * and a period in one call; `own` as one request and one set; `own` with uploader and creation day.
 */
class AgentDriveFindPerPlaceTest extends UnitTestCase
{
    public const int ROUND_TRIP_MILLISECONDS = 400;

    protected function tearDown(): void
    {
        Config::resetSettingOverridesForTest();
        parent::tearDown();
    }

    public static function tearDownAfterClass(): void
    {
        AgentDriveFindSideBySideTest::stopTestServer();
        parent::tearDownAfterClass();
    }

    public function testOurDriveAndThreeRootsAreFourSetsSearchedSideBySideOneRequestEach(): void
    {
        $parallelRun = $this->runOurDriveAndThreeRoots(true, 5.0, [], $parallelAnswer);
        $sequentialRun = $this->runOurDriveAndThreeRoots(false, 5.0, [], $sequentialAnswer);
        fwrite(STDERR, sprintf("\n[findFiles per place] our drive + 3 roots, %d ms per request: side by side %.2f s, one after another %.2f s\n", static::ROUND_TRIP_MILLISECONDS, $parallelRun['seconds'], $sequentialRun['seconds']));

        self::assertSame(['own', 'drivespaces/google-a', 'drivespaces/google-b', 'drivespaces/google-c'], $this->placeKeysOf($parallelAnswer), 'one set per place, our drive first');
        self::assertSame(1, $parallelRun['groupedRequests'], 'our drive: ONE request over its spaces');
        self::assertSame(3, $parallelRun['rootRequests'], 'each root: ONE request for its first page');
        self::assertLessThan($sequentialRun['seconds'] * 0.6, $parallelRun['seconds'], 'side by side, not place after place');
        self::assertLessThan(2 * static::ROUND_TRIP_MILLISECONDS / 1000, $parallelRun['seconds'], 'the roots start while our drive\'s request travels');
        $requestTimes = $parallelRun['requestTimes'];
        foreach (['google-b', 'google-c'] as $otherRoot) {
            self::assertTrue($requestTimes[$otherRoot][0] < $requestTimes['google-a'][1] && $requestTimes['google-a'][0] < $requestTimes[$otherRoot][1], 'google-a and ' . $otherRoot . ' overlap in time');
        }
        self::assertNull($parallelAnswer->continuation, 'no combined continuation');
        foreach ($parallelAnswer->resultSets->getElements() as $agentDriveFindResultSet) {
            self::assertLessThanOrEqual(2, $agentDriveFindResultSet->hitCount, 'the limit applies per place');
        }
        self::assertSame(2, $parallelAnswer->resultSets->findByPlaceKey('drivespaces/google-a')->hitCount);
        self::assertTrue($parallelAnswer->resultSets->findByPlaceKey('drivespaces/google-a')->hasMore);
        self::assertFalse($parallelAnswer->resultSets->findByPlaceKey('drivespaces/google-c')->hasMore);
        self::assertStringStartsWith('## Place 1 of 4: our drive', $parallelAnswer->lines[0]);
    }

    public function testEachSetPagesOnItsOwnAndNeverChangesAnother(): void
    {
        $this->runOurDriveAndThreeRoots(true, 5.0, [], $firstAnswer, $agentDriveFindService, $agentDriveStoresService, $agentDriveMounts);
        $ownHitsBefore = $this->hitPathsOf($firstAnswer->resultSets->findByPlaceKey('own'));
        $secondSet = $firstAnswer->resultSets->findByPlaceKey('drivespaces/google-a');
        self::assertMatchesRegularExpression('/^f[0-9A-Za-z]{10}$/', (string)$secondSet->continuation, 'a short id per set');

        $secondPage = $agentDriveFindService->findAcrossMounts($agentDriveStoresService, $this->buildProvenance(), $agentDriveMounts, $this->buildRequest(2), $secondSet->continuation);

        self::assertSame(['drivespaces/google-a'], $this->placeKeysOf($secondPage), 'the continuation of set 2 pages set 2 only');
        self::assertSame(['drivespaces/google-a/offer-2.pdf', 'drivespaces/google-a/offer-3.pdf'], $this->hitPathsOf($secondPage->resultSets->first()));
        self::assertSame($secondPage->resultSets->first()->continuation, $secondPage->continuation, 'one place: its continuation is the answer\'s');
        self::assertSame($ownHitsBefore, $this->hitPathsOf($firstAnswer->resultSets->findByPlaceKey('own')), 'set 1 stays as it was');

        $thirdSet = $firstAnswer->resultSets->findByPlaceKey('drivespaces/google-b');
        $thirdPage = $agentDriveFindService->findAcrossMounts($agentDriveStoresService, $this->buildProvenance(), $agentDriveMounts, $this->buildRequest(2), $thirdSet->continuation);
        self::assertSame(['drivespaces/google-b'], $this->placeKeysOf($thirdPage));
        self::assertSame(['drivespaces/google-b/offer-2.pdf'], $this->hitPathsOf($thirdPage->resultSets->first()));
        self::assertFalse($thirdPage->resultSets->first()->hasMore);
    }

    public function testARootThatMissesTheDeadlineIsNamedAndTheOthersStand(): void
    {
        $deadlineSeconds = 1.0;
        $run = $this->runOurDriveAndThreeRoots(true, $deadlineSeconds, ['google-c' => 4000], $agentDriveFindAnswer);
        fwrite(STDERR, sprintf("\n[findFiles per place] deadline %.1f s, one root needs 4 s: %.2f s\n", $deadlineSeconds, $run['seconds']));

        self::assertLessThan($deadlineSeconds + 0.5, $run['seconds'], 'the deadline plus one round and the merge');
        $lateSet = $agentDriveFindAnswer->resultSets->findByPlaceKey('drivespaces/google-c');
        self::assertSame(AgentDriveFindResultSet::STATUS_TIMED_OUT, $lateSet->status, 'the late place is named as its own set');
        self::assertNotNull($lateSet->continuation, 'its continuation searches that place again');
        self::assertStringContainsString('not searched in time', implode("\n", $agentDriveFindAnswer->lines));
        self::assertSame(2, $agentDriveFindAnswer->resultSets->findByPlaceKey('drivespaces/google-a')->hitCount, 'the others stand');
        self::assertSame(2, $agentDriveFindAnswer->resultSets->findByPlaceKey('own')->hitCount);
    }

    public function testThreeGoogleRootsByTheAliasWithKindsAndAPeriodAreThreeSetsOfOneCall(): void
    {
        $agentDriveMounts = $this->buildMounts();
        $agentDriveSourceSelection = AgentDriveFindService::normalizeSourceArguments($agentDriveMounts, ['Google Drive'], []);
        self::assertSame(['drivespaces/google-a', 'drivespaces/google-b', 'drivespaces/google-c'], $agentDriveSourceSelection->sources, 'the provider alias names every Google root');
        $run = $this->runOurDriveAndThreeRoots(true, 5.0, [], $agentDriveFindAnswer, $agentDriveFindService, $agentDriveStoresService, $agentDriveMounts, $agentDriveSourceSelection->sources, [], static function (AgentDriveFindRequest $agentDriveFindRequest): void {
            $agentDriveFindRequest->query = 'Präsentation';
            $agentDriveFindRequest->kinds = [AgentDriveFindRequest::KIND_PRESENTATION, AgentDriveFindRequest::KIND_GOOGLE_SLIDES];
            $agentDriveFindRequest->changedSince = Date::fromString('2026-11-01');
            $agentDriveFindRequest->changedUntil = Date::fromString('2026-11-30');
        });

        self::assertSame(['drivespaces/google-a', 'drivespaces/google-b', 'drivespaces/google-c'], $this->placeKeysOf($agentDriveFindAnswer), 'one set per root, our drive not asked');
        self::assertSame(0, $run['groupedRequests']);
        self::assertSame(3, $run['rootRequests']);
        foreach ($run['askedRequests'] as $askedRequest) {
            self::assertSame([AgentDriveFindRequest::KIND_PRESENTATION, AgentDriveFindRequest::KIND_GOOGLE_SLIDES], $askedRequest->kinds, 'the kinds reach every root');
            self::assertSame('2026-11-01', $askedRequest->changedSince?->format('Y-m-d'), 'the period reaches every root');
            self::assertSame('2026-11-30', $askedRequest->changedUntil?->format('Y-m-d'));
        }
    }

    public function testOwnIsOneRequestAndOneSet(): void
    {
        $run = $this->runOurDriveAndThreeRoots(true, 5.0, [], $agentDriveFindAnswer, sources: ['own']);

        self::assertSame(['own'], $this->placeKeysOf($agentDriveFindAnswer));
        self::assertSame(1, $run['groupedRequests'], 'one request over the spaces of ours');
        self::assertSame(0, $run['rootRequests'], 'no connected root asked');
        self::assertSame('our drive', $agentDriveFindAnswer->resultSets->first()->name);
    }

    public function testOwnUploadedByMeOnADayReachesOurDriveAsOneSet(): void
    {
        $run = $this->runOurDriveAndThreeRoots(true, 5.0, [], $agentDriveFindAnswer, sources: ['own'], requestAdjuster: static function (AgentDriveFindRequest $agentDriveFindRequest): void {
            $agentDriveFindRequest->query = '';
            $agentDriveFindRequest->uploadedByMe = true;
            $agentDriveFindRequest->createdSince = Date::fromString('2026-12-13');
            $agentDriveFindRequest->createdUntil = Date::fromString('2026-12-13');
        });

        self::assertSame(['own'], $this->placeKeysOf($agentDriveFindAnswer));
        self::assertSame(1, $run['groupedRequests']);
        $groupedRequest = $run['groupedLoader']->lastGroupedRequest;
        self::assertTrue($groupedRequest->uploadedByMe, 'the uploader reaches the request of our drive');
        self::assertSame('2026-12-13', $groupedRequest->createdSince?->format('Y-m-d'));
        self::assertSame('2026-12-13', $groupedRequest->createdUntil?->format('Y-m-d'));
    }

    /**
     * One findFiles over our drive (own and the space `vertrieb`, one grouped request to the test server) and the
     * three roots `google-a` (5 hits), `google-b` (3) and `google-c` (1), each one request, limit 2
     *
     * @param array<string, int> $slowRootMilliseconds roots whose request takes longer
     * @param string[] $sources
     * @param string[] $spaces
     * @param callable(AgentDriveFindRequest): void|null $requestAdjuster
     * @return array{seconds: float, groupedRequests: int, rootRequests: int, requestTimes: array<string, float[]>, askedRequests: AgentDriveFindRequest[], groupedLoader: GroupedRecordingDriveMountSearchLoader} method-local facts for the test
     */
    protected function runOurDriveAndThreeRoots(
        bool $throughParallelTransport,
        float $deadlineSeconds,
        array $slowRootMilliseconds,
        ?AgentDriveFindAnswer &$agentDriveFindAnswer,
        ?InMemoryContinuationAgentDriveFindService &$agentDriveFindService = null,
        ?AgentDriveStoresService &$agentDriveStoresService = null,
        ?AgentDriveMounts &$agentDriveMounts = null,
        array $sources = [],
        array $spaces = [],
        ?callable $requestAdjuster = null
    ): array {
        $port = AgentDriveFindSideBySideTest::startTestServer();
        $baseUrl = 'http://127.0.0.1:' . $port . '/';
        /** @var AgentDriveParallelSearchesService $agentDriveParallelSearchesService */
        $agentDriveParallelSearchesService = DDDService::instance()->getService(AgentDriveParallelSearchesService::class);
        $httpClient = new GuzzleClient(['handler' => HandlerStack::create($throughParallelTransport ? $agentDriveParallelSearchesService->buildFiberAwareHandler(GuzzleUtils::chooseHandler()) : GuzzleUtils::chooseHandler())]);
        $roundTripDriveFileFinder = new RoundTripDriveFileFinder($httpClient, $baseUrl, ['google-a' => 5, 'google-b' => 3, 'google-c' => 1], static::ROUND_TRIP_MILLISECONDS);
        $roundTripDriveFileFinder->slowMountMilliseconds = $slowRootMilliseconds;
        $groupedLoader = new GroupedRecordingDriveMountSearchLoader($baseUrl);
        $groupedLoader->sleepMilliseconds = static::ROUND_TRIP_MILLISECONDS;
        $agentDriveStoresService = new AgentDriveStoresService();
        $agentDriveStoresService->setAgentDriveFileFinders([new RecordingDriveFileFinder([]), $roundTripDriveFileFinder]);
        $agentDriveStoresService->setAgentDriveMountSearchLoaders([$groupedLoader]);
        $agentDriveMounts = $this->buildMounts();
        $agentDriveFindService = new InMemoryContinuationAgentDriveFindService();
        Config::overrideSettingForTest(AgentDriveFindService::SETTING_MOUNT_DEADLINE_SECONDS, $deadlineSeconds);
        $searchedMounts = $agentDriveFindService->findMountsOfSources($agentDriveStoresService, $agentDriveMounts, $sources, $spaces);
        $agentDriveFindRequest = $this->buildRequest(2);
        if ($requestAdjuster !== null) {
            $requestAdjuster($agentDriveFindRequest);
        }

        $startedAt = hrtime(true);
        $roundTripDriveFileFinder->runStartedAtHr = $startedAt;
        $agentDriveFindAnswer = $agentDriveFindService->findAcrossMounts($agentDriveStoresService, $this->buildProvenance(), $searchedMounts, $agentDriveFindRequest, null);
        return [
            'seconds' => (hrtime(true) - $startedAt) / 1e9,
            'groupedRequests' => $groupedLoader->builtGroupCount + $groupedLoader->builtSearchCount,
            'rootRequests' => $roundTripDriveFileFinder->requestCount,
            'requestTimes' => $roundTripDriveFileFinder->requestTimesByMount,
            'askedRequests' => $roundTripDriveFileFinder->askedRequests,
            'groupedLoader' => $groupedLoader,
        ];
    }

    protected function buildMounts(): AgentDriveMounts
    {
        $agentDriveMounts = new AgentDriveMounts();
        foreach (['own', 'vertrieb'] as $spaceKey) {
            $agentDriveMount = new AgentDriveMount();
            $agentDriveMount->storeName = 'memory';
            $agentDriveMount->mountName = $spaceKey === 'own' ? '' : $spaceKey;
            $agentDriveMount->spaceKey = $spaceKey;
            $agentDriveMount->title = $spaceKey === 'own' ? 'Acme · Team Docs' : 'Vertrieb';
            $agentDriveMount->isOwnDrive = $spaceKey === 'own';
            $agentDriveMounts->add($agentDriveMount);
        }
        foreach (['google-a', 'google-b', 'google-c'] as $rootKey) {
            $agentDriveMount = new AgentDriveMount();
            $agentDriveMount->storeName = 'connected';
            $agentDriveMount->mountName = $rootKey;
            $agentDriveMount->spaceKey = $rootKey;
            $agentDriveMount->title = 'Google Drive ' . $rootKey;
            $agentDriveMount->isConnectedDrive = true;
            $agentDriveMount->connectionProvider = 'GOOGLE';
            $agentDriveMounts->add($agentDriveMount);
        }
        return $agentDriveMounts;
    }

    protected function buildRequest(int $limit): AgentDriveFindRequest
    {
        $agentDriveFindRequest = new AgentDriveFindRequest();
        $agentDriveFindRequest->query = 'offer';
        $agentDriveFindRequest->limit = $limit;
        return $agentDriveFindRequest;
    }

    protected function buildProvenance(): AgentToolCallProvenance
    {
        $callProvenance = AgentToolCallProvenance::forEvalHarness(null);
        $callProvenance->conversationId = 77;
        return $callProvenance;
    }

    /** @return string[] */
    protected function placeKeysOf(AgentDriveFindAnswer $agentDriveFindAnswer): array
    {
        return array_values(array_map(static fn (AgentDriveFindResultSet $agentDriveFindResultSet): string => $agentDriveFindResultSet->placeKey, $agentDriveFindAnswer->resultSets->getElements()));
    }

    /** @return string[] */
    protected function hitPathsOf(?AgentDriveFindResultSet $agentDriveFindResultSet): array
    {
        return $agentDriveFindResultSet === null ? [] : array_values(array_map(static fn ($agentDriveFile): string => $agentDriveFile->path, $agentDriveFindResultSet->hits->getElements()));
    }
}
