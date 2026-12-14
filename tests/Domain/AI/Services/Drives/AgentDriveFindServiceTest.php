<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFile;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindRequest;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindResult;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveSkippedPlace;
use DDD\Domain\AI\Services\Drives\AgentDriveFileFinder;
use DDD\Domain\AI\Services\Drives\AgentDriveFindService;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * `findFiles` over several drives of ours: one place (our drive) whose mounts' hits stand under their identity lines,
 * cut at the limit with the place's continuation that resumes each of its mounts where it stood, places without a
 * search and refusals named.
 */
class AgentDriveFindServiceTest extends UnitTestCase
{
    public function testHitsOfTwoStoresAreMergedUnderTheirPlaces(): void
    {
        [$agentDriveStoresService, $mounts] = $this->buildStores(['own' => 2, 'vertrieb' => 3]);

        $agentDriveFindAnswer = (new AgentDriveFindService())->findAcrossMounts($agentDriveStoresService, AgentToolCallProvenance::forEvalHarness(null), $this->asMounts($mounts), $this->buildRequest(20), null);

        self::assertSame(5, $agentDriveFindAnswer->hitCount);
        self::assertSame('## Place 1 of 1: our drive · 5 hits, no more', $agentDriveFindAnswer->lines[0], 'every space of ours is ONE place');
        self::assertSame('### place own', $agentDriveFindAnswer->lines[1]);
        self::assertSame('### place vertrieb', $agentDriveFindAnswer->lines[4]);
        self::assertSame(1, $agentDriveFindAnswer->resultSets->count());
        self::assertNull($agentDriveFindAnswer->continuation);
        self::assertSame([], $agentDriveFindAnswer->notes);
    }

    public function testTheCutCarriesAContinuationThatResumesEveryPlace(): void
    {
        [$agentDriveStoresService, $mounts] = $this->buildStores(['own' => 3, 'vertrieb' => 3]);
        $agentDriveFindService = new AgentDriveFindService();

        $firstPage = $agentDriveFindService->findAcrossMounts($agentDriveStoresService, AgentToolCallProvenance::forEvalHarness(null), $this->asMounts($mounts), $this->buildRequest(2), null);
        self::assertSame(2, $firstPage->hitCount);
        self::assertNotNull($firstPage->continuation);
        self::assertTrue($firstPage->resultSets->first()->hasMore, 'the place says more exist');
        self::assertSame($firstPage->continuation, $firstPage->resultSets->first()->continuation, 'one place: its continuation is the answer\'s');

        $hitLines = [];
        $continuation = $firstPage->continuation;
        $collect = static function (array $lines) use (&$hitLines): void {
            foreach ($lines as $line) {
                if (str_starts_with($line, '- ')) {
                    $hitLines[] = $line;
                }
            }
        };
        $collect($firstPage->lines);
        for ($page = 0; $continuation !== null && $page < 5; $page++) {
            $nextPage = $agentDriveFindService->findAcrossMounts($agentDriveStoresService, AgentToolCallProvenance::forEvalHarness(null), $this->asMounts($mounts), $this->buildRequest(2), $continuation);
            $collect($nextPage->lines);
            $continuation = $nextPage->continuation;
        }
        self::assertNull($continuation, 'the pages end');
        self::assertCount(6, array_unique($hitLines), 'every hit once over the pages, none twice, none lost');
    }

    public function testAPlaceWithoutASearchAndARefusalAreNamed(): void
    {
        [$agentDriveStoresService, $mounts] = $this->buildStores(['own' => 1, 'refusing' => 0]);
        $silentMount = $this->buildMount('silent');
        $silentMount->storeName = 'nosearch';
        $mounts[] = $silentMount;

        $agentDriveFindAnswer = (new AgentDriveFindService())->findAcrossMounts($agentDriveStoresService, AgentToolCallProvenance::forEvalHarness(null), $this->asMounts($mounts), $this->buildRequest(20), null);

        self::assertSame(1, $agentDriveFindAnswer->hitCount);
        self::assertContains('drivespaces/refusing (refusing): The connection is paused.', $agentDriveFindAnswer->notes);
        self::assertContains('Not searchable here: drivespaces/silent.', $agentDriveFindAnswer->notes, 'the fact in the screened result');
        self::assertContains(AgentDriveFindService::PLACES_WITHOUT_SEARCH_GUIDANCE_LINE, $agentDriveFindAnswer->guidanceLines, 'the advice in the platform note');
        foreach ($agentDriveFindAnswer->notes as $note) {
            self::assertStringNotContainsString('listFiles', $note);
        }
    }

    public function testTheAnswerNamesThePlacesSearchedAndSkippedWithDurationAndTime(): void
    {
        [$agentDriveStoresService, $mounts] = $this->buildStores(['own' => 2, 'refusing' => 0]);
        $silentMount = $this->buildMount('silent');
        $silentMount->storeName = 'nosearch';
        $mounts[] = $silentMount;

        $agentDriveFindAnswer = (new AgentDriveFindService())->findAcrossMounts($agentDriveStoresService, AgentToolCallProvenance::forEvalHarness(null), $this->asMounts($mounts), $this->buildRequest(20), null);

        self::assertSame(1, $agentDriveFindAnswer->searchedPlaces->count());
        self::assertSame(2, $agentDriveFindAnswer->searchedPlaces->first()->hitCount);
        $reasonKinds = array_map(static fn ($agentDriveSkippedPlace): string => $agentDriveSkippedPlace->reasonKind, $agentDriveFindAnswer->skippedPlaces->getElements());
        sort($reasonKinds);
        self::assertSame([AgentDriveSkippedPlace::REASON_KIND_NOT_SEARCHABLE, AgentDriveSkippedPlace::REASON_KIND_REFUSED], $reasonKinds);
        self::assertNotNull($agentDriveFindAnswer->searchedAt);
        self::assertGreaterThanOrEqual(0, $agentDriveFindAnswer->durationMilliseconds);
    }

    public function testTheContinuationIsAShortIdKeptPerConversation(): void
    {
        [$agentDriveStoresService, $mounts] = $this->buildStores(['own' => 3, 'vertrieb' => 3]);
        $agentDriveFindService = new class extends AgentDriveFindService {
            /** @var array<string, string> method-local test store */
            public array $storedTextsByKey = [];

            protected function storeContinuationText(string $cacheKey, string $fullContinuation, int $ttlSeconds): bool
            {
                $this->storedTextsByKey[$cacheKey] = $fullContinuation;
                return true;
            }

            protected function findStoredContinuationText(string $cacheKey): ?string
            {
                return $this->storedTextsByKey[$cacheKey] ?? null;
            }
        };
        $conversationProvenance = AgentToolCallProvenance::forEvalHarness(null);
        $conversationProvenance->conversationId = 41;

        $firstPage = $agentDriveFindService->findAcrossMounts($agentDriveStoresService, $conversationProvenance, $this->asMounts($mounts), $this->buildRequest(2), null);
        self::assertMatchesRegularExpression('/^f[0-9A-Za-z]{10}$/', (string)$firstPage->continuation, 'a short opaque id');
        $longContinuation = (string)reset($agentDriveFindService->storedTextsByKey);
        self::assertGreaterThan(20, strlen($longContinuation));

        $secondPage = $agentDriveFindService->findAcrossMounts($agentDriveStoresService, $conversationProvenance, $this->asMounts($mounts), $this->buildRequest(2), $firstPage->continuation);
        self::assertSame(2, $secondPage->hitCount);
        self::assertMatchesRegularExpression('/^f[0-9A-Za-z]{10}$/', (string)$secondPage->continuation);

        // an old long token is still taken
        $fromLongToken = $agentDriveFindService->findAcrossMounts($agentDriveStoresService, $conversationProvenance, $this->asMounts($mounts), $this->buildRequest(2), $longContinuation);
        self::assertSame(2, $fromLongToken->hitCount);

        // another conversation, or a mistyped id, is refused with a clear message
        $otherProvenance = AgentToolCallProvenance::forEvalHarness(null);
        $otherProvenance->conversationId = 42;
        try {
            $agentDriveFindService->findAcrossMounts($agentDriveStoresService, $otherProvenance, $this->asMounts($mounts), $this->buildRequest(2), $firstPage->continuation);
            self::fail('a short id of another conversation is refused');
        } catch (BadRequestException $refused) {
            self::assertSame(AgentDriveFindService::SHORT_CONTINUATION_UNKNOWN_MESSAGE, $refused->getMessage());
        }
    }

    public function testWithoutACacheThatKeepsItTheContinuationStaysTheFullToken(): void
    {
        [$agentDriveStoresService, $mounts] = $this->buildStores(['own' => 3]);
        $agentDriveFindService = new class extends AgentDriveFindService {
            protected function storeContinuationText(string $cacheKey, string $fullContinuation, int $ttlSeconds): bool
            {
                return false;
            }
        };

        $firstPage = $agentDriveFindService->findAcrossMounts($agentDriveStoresService, AgentToolCallProvenance::forEvalHarness(null), $this->asMounts($mounts), $this->buildRequest(2), null);
        self::assertFalse(AgentDriveFindService::isShortContinuation((string)$firstPage->continuation));
        self::assertNotNull(AgentDriveFindService::decodeContinuation((string)$firstPage->continuation));
    }

    public function testAPlaceWithOnlyWeakHitsIsSearchedNotRefused(): void
    {
        $agentDriveStoresService = new AgentDriveStoresService();
        $agentDriveStoresService->setAgentDriveFileFinders([new class implements AgentDriveFileFinder {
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
                $agentDriveFindResult = new AgentDriveFindResult();
                $agentDriveFindResult->placeLine = 'place ' . $agentDriveMount->mountName;
                $agentDriveFindResult->nothingFoundNote = '1 weak hit left out';
                return $agentDriveFindResult;
            }
        }]);

        $agentDriveFindAnswer = (new AgentDriveFindService())->findAcrossMounts($agentDriveStoresService, AgentToolCallProvenance::forEvalHarness(null), $this->asMounts([$this->buildMount('sales'), $this->buildMount('projects')]), $this->buildRequest(20), null);

        self::assertSame(2, $agentDriveFindAnswer->searchedPlaces->count(), 'both places are searched, with 0 hits');
        self::assertSame(0, $agentDriveFindAnswer->skippedPlaces->count(), 'nothing is refused');
        self::assertContains('drivespaces/sales (sales): searched, nothing found (1 weak hit left out).', $agentDriveFindAnswer->notes);
    }

    public function testAForeignContinuationIsRefused(): void
    {
        $this->expectException(BadRequestException::class);
        AgentDriveFindService::decodeContinuation('not-a-continuation');
    }

    protected function buildRequest(int $limit): AgentDriveFindRequest
    {
        $agentDriveFindRequest = new AgentDriveFindRequest();
        $agentDriveFindRequest->query = 'plan';
        $agentDriveFindRequest->limit = $limit;
        return $agentDriveFindRequest;
    }

    protected function buildMount(string $mountName): AgentDriveMount
    {
        $agentDriveMount = new AgentDriveMount();
        $agentDriveMount->storeName = 'memory';
        $agentDriveMount->mountName = $mountName;
        $agentDriveMount->spaceKey = $mountName;
        $agentDriveMount->title = $mountName;
        $agentDriveMount->isOwnDrive = $mountName === 'own';
        return $agentDriveMount;
    }

    /**
     * Stores whose finder answers `$hitCountsByMount` hits per mount, `limit` at a time with an offset continuation;
     * the mount `refusing` refuses.
     *
     * @param array<string, int> $hitCountsByMount
     * @return array{0: AgentDriveStoresService, 1: AgentDriveMount[]}
     */
    protected function buildStores(array $hitCountsByMount): array
    {
        $agentDriveStoresService = new AgentDriveStoresService();
        $agentDriveStoresService->setAgentDriveFileFinders([new class ($hitCountsByMount) implements AgentDriveFileFinder {
            /** @param array<string, int> $hitCountsByMount */
            public function __construct(protected array $hitCountsByMount)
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
                if ($agentDriveMount->mountName === 'refusing') {
                    throw new ForbiddenException('The connection is paused.');
                }
                $agentDriveFindResult = new AgentDriveFindResult();
                $agentDriveFindResult->placeLine = 'place ' . $agentDriveMount->mountName;
                $offset = (int)($agentDriveFindRequest->continuation ?? 0);
                $hitCount = $this->hitCountsByMount[$agentDriveMount->mountName] ?? 0;
                for ($hitIndex = $offset; $hitIndex < min($hitCount, $offset + $agentDriveFindRequest->limit); $hitIndex++) {
                    $agentDriveFile = new AgentDriveFile();
                    $agentDriveFile->path = $agentDriveMount->mountName . '/plan-' . $hitIndex . '.md';
                    $agentDriveFile->reference = 'drive/' . $hitIndex;
                    $agentDriveFindResult->agentDriveFiles->add($agentDriveFile);
                }
                if ($offset + $agentDriveFindRequest->limit < $hitCount) {
                    $agentDriveFindResult->continuation = (string)($offset + $agentDriveFindRequest->limit);
                }
                return $agentDriveFindResult;
            }
        }]);
        $mounts = array_map(fn (string $mountName): AgentDriveMount => $this->buildMount($mountName), array_keys($hitCountsByMount));
        return [$agentDriveStoresService, $mounts];
    }

    /** @param AgentDriveMount[] $mountList */
    protected function asMounts(array $mountList): \DDD\Domain\AI\Entities\Drives\AgentDriveMounts
    {
        $agentDriveMounts = new \DDD\Domain\AI\Entities\Drives\AgentDriveMounts();
        $agentDriveMounts->add(...$mountList);
        return $agentDriveMounts;
    }
}
