<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Domain\AI\Services\Drives\AgentFileTransfersService;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Libs\Config;
use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveFileSaveRequestDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveFilesListRequestDto;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\InMemoryAgentDriveStore;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A space the call names by `drivespaces/<name>/` but did not mount is asked of the stores (AgentDriveNamedMountFinder)
 * before the name is refused; the found mount joins the call's mounts and keeps the mode rules of every mount.
 */
class AgentDriveNamedMountTest extends UnitTestCase
{
    protected InMemoryAgentDriveStore $inMemoryAgentDriveStore;

    protected AgentDriveStoresService $agentDriveStoresService;

    protected function setUp(): void
    {
        parent::setUp();
        if (Config::getSetting('Base.LazyLoad.defaultRepoType') === null) {
            LazyLoadRepo::setDafaultRepoType(LazyLoadRepo::DB);
        }
        $this->inMemoryAgentDriveStore = new InMemoryAgentDriveStore();
        $this->agentDriveStoresService = new AgentDriveStoresService();
        $this->agentDriveStoresService->setAgentDriveStores([$this->inMemoryAgentDriveStore]);
    }

    public function testASpaceTheStoreOpensByNameResolvesAndJoinsTheMountsOfTheCall(): void
    {
        $this->inMemoryAgentDriveStore->namedSpaceModesByMountName['record-77'] = AgentDriveMount::MODE_READ_WRITE;
        $callProvenance = AgentToolCallProvenance::forEvalHarness(null);
        $agentDriveMounts = $this->agentDriveStoresService->findMountsOfCall($callProvenance);

        $agentDrivePath = $this->agentDriveStoresService->resolveDrivePath($agentDriveMounts, 'drivespaces/record-77/Offers/Offer.pdf', $callProvenance);

        self::assertSame('record-77', $agentDrivePath->agentDriveMount->mountName);
        self::assertSame(InMemoryAgentDriveStore::STORE_NAME, $agentDrivePath->agentDriveMount->storeName);
        self::assertSame('Offers/Offer.pdf', $agentDrivePath->pathInMount);
        self::assertSame(AgentDriveMount::MODE_READ_WRITE, $agentDrivePath->agentDriveMount->getEffectiveWriteMode());
        self::assertSame($agentDrivePath->agentDriveMount, $agentDriveMounts->findByMountName('record-77'), 'the mount joins the call');

        $this->agentDriveStoresService->resolveDrivePath($agentDriveMounts, 'drivespaces/record-77/Notes.md', $callProvenance);
        self::assertSame(['record-77'], $this->inMemoryAgentDriveStore->askedMountNames, 'a later path of the call is not asked again');
    }

    public function testAStoreAnsweringNullKeepsTheRefusal(): void
    {
        $callProvenance = AgentToolCallProvenance::forEvalHarness(null);
        $agentDriveMounts = $this->agentDriveStoresService->findMountsOfCall($callProvenance);

        try {
            $this->agentDriveStoresService->resolveDrivePath($agentDriveMounts, 'drivespaces/world-31/Reports', $callProvenance);
            self::fail('a space no store answers is refused');
        } catch (BadRequestException $badRequestException) {
            self::assertStringContainsString('"drivespaces/world-31/Reports" names no mounted space. Mounted: the own drive "World "Sommer"" (paths without prefix; findFiles takes its title alone for the whole own drive), drivespaces/library.', $badRequestException->getMessage());
        }
        self::assertSame(['world-31'], $this->inMemoryAgentDriveStore->askedMountNames);
    }

    public function testWithoutTheCallTheStoresAreNotAsked(): void
    {
        $this->inMemoryAgentDriveStore->namedSpaceModesByMountName['record-77'] = AgentDriveMount::MODE_READ_WRITE;
        $agentDriveMounts = $this->agentDriveStoresService->findMountsOfCall(AgentToolCallProvenance::forEvalHarness(null));

        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('names no mounted space');
        $this->agentDriveStoresService->resolveDrivePath($agentDriveMounts, 'drivespaces/record-77/Offers');
    }

    public function testAnOutwardVisibleNamedSpaceIsWrittenWithConsent(): void
    {
        $this->inMemoryAgentDriveStore->namedSpaceModesByMountName['record-77'] = AgentDriveMount::MODE_READ_WRITE;
        $callProvenance = AgentToolCallProvenance::forEvalHarness(null);
        $agentDriveMounts = $this->agentDriveStoresService->findMountsOfCall($callProvenance);

        $namedMount = $this->agentDriveStoresService->findNamedMountOfCall($agentDriveMounts, $callProvenance, 'record-77');
        $namedMount->isOutwardVisible = true;

        self::assertSame(AgentDriveMount::MODE_WRITE_WITH_CONSENT, $namedMount->getEffectiveWriteMode());
    }

    public function testAnEvalWorkspaceKeepsANamedSpaceReadOnlyUnlessTheCaseNamesIt(): void
    {
        $this->inMemoryAgentDriveStore->namedSpaceModesByMountName['record-77'] = AgentDriveMount::MODE_READ_WRITE;
        $this->inMemoryAgentDriveStore->namedSpaceModesByMountName['campaign-42'] = AgentDriveMount::MODE_READ_WRITE;
        $callProvenance = $this->buildEvalWorkspaceProvenance(['campaign-*']);
        $agentDriveMounts = $this->agentDriveStoresService->findMountsOfCall($callProvenance);

        $readOnlyPath = $this->agentDriveStoresService->resolveDrivePath($agentDriveMounts, 'drivespaces/record-77/Offers', $callProvenance);
        $writablePath = $this->agentDriveStoresService->resolveDrivePath($agentDriveMounts, 'drivespaces/campaign-42/Offers', $callProvenance);

        self::assertSame(AgentDriveMount::MODE_READ_ONLY, $readOnlyPath->agentDriveMount->getEffectiveWriteMode());
        self::assertSame(AgentDriveMount::MODE_READ_WRITE, $writablePath->agentDriveMount->getEffectiveWriteMode());
    }

    public function testACopyIntoANamedSpaceOfAnEvalWorkspaceIsRefused(): void
    {
        $this->inMemoryAgentDriveStore->namedSpaceModesByMountName['record-77'] = AgentDriveMount::MODE_READ_WRITE;
        $saveRequestDto = new AgentDriveFileSaveRequestDto();
        $saveRequestDto->paths = ['reports/Plan.md'];
        $saveRequestDto->to = 'drivespaces/record-77/Offers';

        $this->expectException(ForbiddenException::class);
        $this->expectExceptionMessage('drivespaces/record-77 is read-only for you');
        (new AgentFilesMCPPackage())->copyFiles($saveRequestDto, $this->agentDriveStoresService, new AgentFileTransfersService(), $this->createMock(OwnerConsentsService::class), $this->buildEvalWorkspaceProvenance([]));
    }

    public function testListFilesAndCopyFilesReachANamedSpace(): void
    {
        $this->inMemoryAgentDriveStore->namedSpaceModesByMountName['record-77'] = AgentDriveMount::MODE_READ_WRITE;
        $this->inMemoryAgentDriveStore->referencesByPath['drivespaces/record-77/Offers/Offer.pdf'] = 'drive/9';
        $agentFilesMCPPackage = new AgentFilesMCPPackage();
        $listRequestDto = new AgentDriveFilesListRequestDto();
        $listRequestDto->path = 'drivespaces/record-77/Offers';

        $listing = $agentFilesMCPPackage->listFiles($listRequestDto, $this->agentDriveStoresService, AgentToolCallProvenance::forEvalHarness(null));
        self::assertStringContainsString('drivespaces/record-77/Offers/Offer.pdf', $listing->toLlmMarkdown());

        $saveRequestDto = new AgentDriveFileSaveRequestDto();
        $saveRequestDto->paths = ['reports/Plan.md'];
        $saveRequestDto->to = 'drivespaces/record-77/Offers';
        $agentFilesMCPPackage->copyFiles($saveRequestDto, $this->agentDriveStoresService, new AgentFileTransfersService(), $this->createMock(OwnerConsentsService::class), AgentToolCallProvenance::forEvalHarness(null));
        self::assertSame(['reports/Plan.md -> drivespaces/record-77/Offers/Plan.md'], $this->inMemoryAgentDriveStore->savedLines);
    }

    /** @param string[] $writableMountNamePatterns */
    protected function buildEvalWorkspaceProvenance(array $writableMountNamePatterns): AgentToolCallProvenance
    {
        $conversation = AIConversation::newInstance();
        $conversation->runSettings = RunSettings::newInstance();
        $conversation->runSettings->workspaceKey = 'eval-case-r1-abc';
        $conversation->runSettings->writableMountNamePatterns = $writableMountNamePatterns;
        return AgentToolCallProvenance::forEvalHarness(null, $conversation);
    }
}
