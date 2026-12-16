<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFile;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindRequest;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindResult;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveMounts;
use DDD\Domain\AI\Services\Drives\AgentDriveFileFinder;
use DDD\Domain\AI\Services\Drives\AgentDriveFindService;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveFindMcpResponseDto;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The hits per place without paging: a place whose store knows the total over every page states it in its heading
 * ("2 of 340 hits"), a lower bound as "at least"; a place whose store cannot tell says "total unknown"; the platform
 * note of a cut answer says never to page to count.
 */
class AgentDriveFindTotalHitCountTest extends UnitTestCase
{
    public function testAPlaceWhoseStoreKnowsTheTotalStatesIt(): void
    {
        $agentDriveFindAnswer = $this->findInMounts(['own' => [340, false], 'vertrieb' => [12, false]]);

        $ourDrive = $agentDriveFindAnswer->resultSets->first();
        self::assertSame(352, $ourDrive->totalHitCount, 'the totals of the mounts of one place add up');
        self::assertStringStartsWith('## Place 1 of 1: our drive · 2 of 352 hits, more exist (continuation of this place only: ', $agentDriveFindAnswer->lines[0]);
    }

    public function testALowerBoundIsStatedAsAtLeast(): void
    {
        $agentDriveFindAnswer = $this->findInMounts(['own' => [500, true]]);

        self::assertStringStartsWith('## Place 1 of 1: own drive · 2 of at least 500 hits, more exist', $agentDriveFindAnswer->lines[0]);
    }

    public function testAPlaceWhoseStoreCannotTellSaysTheTotalIsUnknown(): void
    {
        $agentDriveFindAnswer = $this->findInMounts(['own' => [340, false], 'vertrieb' => [null, false]]);

        self::assertNull($agentDriveFindAnswer->resultSets->first()->totalHitCount, 'one mount without a total: the place has none');
        self::assertStringStartsWith('## Place 1 of 1: our drive · 2 hits, more exist, total unknown (continuation of this place only: ', $agentDriveFindAnswer->lines[0]);
    }

    public function testTheCutAnswerSaysNeverToPageToCount(): void
    {
        $agentDriveFindMcpResponseDto = new AgentDriveFindMcpResponseDto();
        $agentDriveFindMcpResponseDto->continuation = 'f0123456789';

        self::assertStringContainsString(AgentDriveFindMcpResponseDto::COUNT_HITS_GUIDANCE_LINE, (string)$agentDriveFindMcpResponseDto->buildPlatformNoteForModel());
        self::assertStringContainsString('Never page to count hits', AgentDriveFindMcpResponseDto::COUNT_HITS_GUIDANCE_LINE);
        self::assertNull((new AgentDriveFindMcpResponseDto())->buildPlatformNoteForModel(), 'no note without more hits');
    }

    /**
     * Every mount holds more hits than the page (limit 2); `$totalsByMount` = mount name => [the store's total or
     * null, whether it is a lower bound]
     *
     * @param array<string, array{0: int|null, 1: bool}> $totalsByMount
     */
    protected function findInMounts(array $totalsByMount): \DDD\Domain\AI\Entities\Drives\AgentDriveFindAnswer
    {
        $agentDriveStoresService = new AgentDriveStoresService();
        $agentDriveStoresService->setAgentDriveFileFinders([new class ($totalsByMount) implements AgentDriveFileFinder {
            /** @param array<string, array{0: int|null, 1: bool}> $totalsByMount */
            public function __construct(protected array $totalsByMount)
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
                $agentDriveFindResult = new AgentDriveFindResult();
                for ($hitIndex = 0; $hitIndex < $agentDriveFindRequest->limit; $hitIndex++) {
                    $agentDriveFile = new AgentDriveFile();
                    $agentDriveFile->path = $agentDriveMount->spaceKey . '/certificate-' . $hitIndex . '.pdf';
                    $agentDriveFile->reference = 'drive/' . $agentDriveMount->spaceKey . $hitIndex;
                    $agentDriveFindResult->agentDriveFiles->add($agentDriveFile);
                }
                $agentDriveFindResult->continuation = 'next';
                [$agentDriveFindResult->totalHitCount, $agentDriveFindResult->isTotalHitCountAtLeast] = $this->totalsByMount[$agentDriveMount->spaceKey];
                return $agentDriveFindResult;
            }
        }]);
        $agentDriveMounts = new AgentDriveMounts();
        foreach (array_keys($totalsByMount) as $mountName) {
            $agentDriveMount = new AgentDriveMount();
            $agentDriveMount->storeName = 'memory';
            $agentDriveMount->mountName = $mountName === 'own' ? '' : $mountName;
            $agentDriveMount->spaceKey = $mountName;
            $agentDriveMount->title = $mountName;
            $agentDriveMount->isOwnDrive = $mountName === 'own';
            $agentDriveMounts->add($agentDriveMount);
        }
        $agentDriveFindRequest = new AgentDriveFindRequest();
        $agentDriveFindRequest->query = 'Zertifikat';
        $agentDriveFindRequest->limit = 2;
        return (new AgentDriveFindService())->findAcrossMounts($agentDriveStoresService, AgentToolCallProvenance::forEvalHarness(null), $agentDriveMounts, $agentDriveFindRequest, null);
    }
}
