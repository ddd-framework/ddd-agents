<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindRequest;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindResult;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindResultSet;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveMounts;
use DDD\Domain\AI\Services\Drives\AgentDriveFindService;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Infrastructure\Libs\Config;
use DDD\Tests\Agents\Support\Drives\QuickAnswerGroupedDriveMountSearchLoader;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A place whose drive service answers slowly (2.26.1): the store's quick answer (names only) stands in for a search
 * that passed the deadline, the set is searched with the missing part named, and the answer does not offer the same
 * continuation as the remedy; a store without a quick answer leaves the place timed out with its continuation (a
 * transient miss, the same search may help). A result whose passages did not load is named the same way.
 */
class AgentDriveFindSlowPlaceTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        Config::resetSettingOverridesForTest();
        AgentDriveFindSideBySideTest::stopTestServer();
        parent::tearDown();
    }

    public function testASlowPlaceAnswersByNameAndIsNotOfferedTheSameSearchAgain(): void
    {
        $groupedLoader = $this->buildSlowGroupedLoader();
        $agentDriveFindAnswer = (new AgentDriveFindService())->findAcrossMounts($this->buildStoresService($groupedLoader), AgentToolCallProvenance::forEvalHarness(null), $this->buildMounts(['own', 'team']), $this->buildRequest(), null);

        self::assertSame(['own', 'team'], $groupedLoader->quickAnsweredMounts);
        $ownSet = $agentDriveFindAnswer->resultSets->first();
        self::assertSame(AgentDriveFindResultSet::STATUS_SEARCHED, $ownSet->status, 'searched with a part missing, not timed out');
        self::assertSame(AgentDriveFindResult::PARTIAL_REASON_NAMES_ONLY, $ownSet->partialReason);
        self::assertSame(2, $agentDriveFindAnswer->hitCount, 'the quick hits are listed');
        self::assertSame(0, $agentDriveFindAnswer->skippedPlaces->count());
        $lines = implode("\n", $agentDriveFindAnswer->lines);
        self::assertStringNotContainsString('not searched in time', $lines);
        self::assertContains('drivespaces/team (team): content not searched in time; the hits were found by their names only.', $agentDriveFindAnswer->notes);
        self::assertContains(AgentDriveFindService::PARTIAL_GUIDANCE_LINE, $agentDriveFindAnswer->guidanceLines);
        self::assertNotContains(AgentDriveFindService::DEADLINE_GUIDANCE_LINE, $agentDriveFindAnswer->guidanceLines, 'no "pass the continuation" for a slow place');
    }

    public function testAPlaceWithoutAQuickAnswerStaysTimedOutWithItsContinuation(): void
    {
        $groupedLoader = $this->buildSlowGroupedLoader();
        $groupedLoader->answersByNameWhenLate = false;
        $agentDriveFindAnswer = (new AgentDriveFindService())->findAcrossMounts($this->buildStoresService($groupedLoader), AgentToolCallProvenance::forEvalHarness(null), $this->buildMounts(['own', 'team']), $this->buildRequest(), null);

        $ownSet = $agentDriveFindAnswer->resultSets->first();
        self::assertTrue($ownSet->isTimedOut());
        self::assertNull($ownSet->partialReason);
        self::assertNotNull($ownSet->continuation, 'a transient miss: the continuation searches it again');
        self::assertContains(AgentDriveFindService::DEADLINE_GUIDANCE_LINE, $agentDriveFindAnswer->guidanceLines);
        self::assertStringContainsString('not searched in time (continuation of this place only: ', implode("\n", $agentDriveFindAnswer->lines));
    }

    public function testTheNoteOfPassagesNotLoaded(): void
    {
        self::assertSame(
            'own drive: content passages not loaded in time (the hits are listed without them).',
            sprintf(AgentDriveFindService::PARTIAL_NOTES_BY_REASON[AgentDriveFindResult::PARTIAL_REASON_PASSAGES_NOT_LOADED], 'own drive')
        );
        self::assertSame(array_keys(AgentDriveFindService::PARTIAL_NOTES_BY_REASON), AgentDriveFindResult::PARTIAL_REASONS, 'every reason has its note');
    }

    /** The grouped loader whose one request answers after 3 s, past a deadline of 1 s */
    protected function buildSlowGroupedLoader(): QuickAnswerGroupedDriveMountSearchLoader
    {
        $port = AgentDriveFindSideBySideTest::startTestServer();
        Config::overrideSettingForTest(AgentDriveFindService::SETTING_MOUNT_DEADLINE_SECONDS, 1.0);
        $groupedLoader = new QuickAnswerGroupedDriveMountSearchLoader('http://127.0.0.1:' . $port . '/');
        $groupedLoader->sleepMilliseconds = 3000;
        return $groupedLoader;
    }

    protected function buildStoresService(QuickAnswerGroupedDriveMountSearchLoader $groupedLoader): AgentDriveStoresService
    {
        $agentDriveStoresService = new AgentDriveStoresService();
        $agentDriveStoresService->setAgentDriveFileFinders([new RecordingDriveFileFinder([])]);
        $agentDriveStoresService->setAgentDriveMountSearchLoaders([$groupedLoader]);
        return $agentDriveStoresService;
    }

    protected function buildRequest(): AgentDriveFindRequest
    {
        $agentDriveFindRequest = new AgentDriveFindRequest();
        $agentDriveFindRequest->query = 'plan';
        $agentDriveFindRequest->limit = 20;
        return $agentDriveFindRequest;
    }

    /** @param string[] $mountNames `own` is the own drive */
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
            $agentDriveMounts->add($agentDriveMount);
        }
        return $agentDriveMounts;
    }
}
