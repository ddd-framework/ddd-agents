<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\StepTexts\OwnerConsentStepTexts;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Domain\AI\Services\Drives\AgentFileTransfersService;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Libs\Config;
use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveFileSaveRequestDto;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\InMemoryAgentDriveStore;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\MountDecidingAgentDriveStoresService;
use DDD\Tests\Agents\Support\TemporaryApplicationConfigDirectory;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The setting `AI.drives.outwardWritesNeedConsent` and the hook `AgentDriveStoresService::isOutwardWriteConsentRequired()`:
 * a READ_WRITE mount of an outward-visible space asks the owner by default; with the setting false (or the hook saying
 * no for that mount) it is written like any READ_WRITE mount, and the state line still names who sees the space.
 * READ_ONLY mounts (connected drives among them) and an explicit WRITE_WITH_CONSENT stay as they are.
 */
class AgentDriveOutwardWriteConsentTest extends UnitTestCase
{
    protected InMemoryAgentDriveStore $inMemoryAgentDriveStore;

    /** The application config of a test that sets `AI.drives.outwardWritesNeedConsent`; removed after it */
    protected ?TemporaryApplicationConfigDirectory $temporaryApplicationConfigDirectory = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (Config::getSetting('Base.LazyLoad.defaultRepoType') === null) {
            LazyLoadRepo::setDafaultRepoType(LazyLoadRepo::DB);
        }
        $this->inMemoryAgentDriveStore = new InMemoryAgentDriveStore();
        $this->inMemoryAgentDriveStore->libraryMode = AgentDriveMount::MODE_READ_WRITE;
        $this->inMemoryAgentDriveStore->libraryIsOutwardVisible = true;
        $this->inMemoryAgentDriveStore->libraryAudienceDescription = 'partner users of World 31';
    }

    protected function tearDown(): void
    {
        $this->temporaryApplicationConfigDirectory?->remove();
        $this->temporaryApplicationConfigDirectory = null;
        parent::tearDown();
    }

    public function testThePackageDefaultAsksTheOwnerAsBefore(): void
    {
        self::assertTrue(Config::get(AgentDriveStoresService::OUTWARD_WRITES_NEED_CONSENT_SETTING), 'the package file sets true');
        $libraryMount = $this->findLibraryMount($this->buildAgentDriveStoresService());

        self::assertTrue($libraryMount->isOutwardWriteConsentRequired);
        self::assertSame(AgentDriveMount::MODE_WRITE_WITH_CONSENT, $libraryMount->getEffectiveWriteMode());
        self::assertSame('mount drivespaces/library · partner users of World 31 · write with consent', $libraryMount->buildStateLine());
    }

    public function testTheDefaultCopyIntoAnOutwardVisibleSpaceWaitsForTheConsent(): void
    {
        $ownerConsentsService = $this->createMock(OwnerConsentsService::class);
        $ownerConsentsService->expects(self::once())->method('requireOwnerConsentForStep')->willThrowException(new ForbiddenException('not confirmed'));

        try {
            $this->copyPlanIntoLibrary($this->buildAgentDriveStoresService(), $ownerConsentsService);
            self::fail('the copy must wait for the consent');
        } catch (ForbiddenException) {
        }
        self::assertSame([], $this->inMemoryAgentDriveStore->savedLines);
    }

    public function testWithTheSettingOffAnOutwardVisibleSpaceIsWrittenWithoutAConsentAndStillNamedOutwardVisible(): void
    {
        $this->setOutwardWritesNeedConsent(false);
        $agentDriveStoresService = $this->buildAgentDriveStoresService();
        $libraryMount = $this->findLibraryMount($agentDriveStoresService);

        self::assertFalse($libraryMount->isOutwardWriteConsentRequired);
        self::assertTrue($libraryMount->isOutwardVisible, 'the space stays outward-visible');
        self::assertSame(AgentDriveMount::MODE_READ_WRITE, $libraryMount->getEffectiveWriteMode());
        self::assertSame('mount drivespaces/library · partner users of World 31 · rw', $libraryMount->buildStateLine(), 'the agent still reads who sees the change');

        $ownerConsentsService = $this->createMock(OwnerConsentsService::class);
        $ownerConsentsService->expects(self::never())->method('requireOwnerConsentForStep');
        $this->copyPlanIntoLibrary($agentDriveStoresService, $ownerConsentsService);
        self::assertCount(1, $this->inMemoryAgentDriveStore->savedLines, 'the copy ran without a card');
    }

    public function testTheHostHookDecidesPerMount(): void
    {
        $this->inMemoryAgentDriveStore->partnersMode = AgentDriveMount::MODE_READ_WRITE;
        $this->inMemoryAgentDriveStore->partnersIsOutwardVisible = true;
        $mountDecidingAgentDriveStoresService = new MountDecidingAgentDriveStoresService();
        $mountDecidingAgentDriveStoresService->mountNamesWithoutConsent = ['library'];
        $mountDecidingAgentDriveStoresService->setAgentDriveStores([$this->inMemoryAgentDriveStore]);

        $agentDriveMounts = $mountDecidingAgentDriveStoresService->findMountsOfCall(AgentToolCallProvenance::forEvalHarness(null));

        self::assertSame(AgentDriveMount::MODE_READ_WRITE, $agentDriveMounts->findByMountName('library')->getEffectiveWriteMode());
        self::assertSame(AgentDriveMount::MODE_WRITE_WITH_CONSENT, $agentDriveMounts->findByMountName('partners')->getEffectiveWriteMode());
    }

    public function testADecisionTheStoreMadeIsKeptSoTheStateLineMatchesThePlace(): void
    {
        // a connected-drive place at SEND_BY_RULE: the store says its writes need no consent of the mount (the
        // connection's gate decides); the package default (true) must not turn it into "write with consent"
        $this->inMemoryAgentDriveStore->libraryOutwardWriteConsentRequired = false;
        $libraryMount = $this->findLibraryMount($this->buildAgentDriveStoresService());

        self::assertFalse($libraryMount->isOutwardWriteConsentRequired);
        self::assertSame(AgentDriveMount::MODE_READ_WRITE, $libraryMount->getEffectiveWriteMode());
        self::assertSame('mount drivespaces/library · partner users of World 31 · rw', $libraryMount->buildStateLine());

        // and the other way round: a store that asks for consent keeps it although the application switched the setting off
        $this->setOutwardWritesNeedConsent(false);
        $this->inMemoryAgentDriveStore->libraryOutwardWriteConsentRequired = true;
        $libraryMount = $this->findLibraryMount($this->buildAgentDriveStoresService());
        self::assertTrue($libraryMount->isOutwardWriteConsentRequired);
        self::assertSame(AgentDriveMount::MODE_WRITE_WITH_CONSENT, $libraryMount->getEffectiveWriteMode());
    }

    public function testTheHookIsNotAskedForAMountTheStoreDecided(): void
    {
        $this->inMemoryAgentDriveStore->libraryOutwardWriteConsentRequired = false;
        $this->inMemoryAgentDriveStore->partnersMode = AgentDriveMount::MODE_READ_WRITE;
        $this->inMemoryAgentDriveStore->partnersIsOutwardVisible = true;
        $mountDecidingAgentDriveStoresService = new MountDecidingAgentDriveStoresService();
        $mountDecidingAgentDriveStoresService->setAgentDriveStores([$this->inMemoryAgentDriveStore]);

        $agentDriveMounts = $mountDecidingAgentDriveStoresService->findMountsOfCall(AgentToolCallProvenance::forEvalHarness(null));

        self::assertSame(AgentDriveMount::MODE_READ_WRITE, $agentDriveMounts->findByMountName('library')->getEffectiveWriteMode(), 'the store\'s no stays');
        self::assertSame(AgentDriveMount::MODE_WRITE_WITH_CONSENT, $agentDriveMounts->findByMountName('partners')->getEffectiveWriteMode(), 'an undecided mount is still decided by the hook');
    }

    public function testTheHookAlsoDecidesASpaceOpenedByName(): void
    {
        $this->inMemoryAgentDriveStore->namedSpaceModesByMountName['record-77'] = AgentDriveMount::MODE_READ_WRITE;
        $this->setOutwardWritesNeedConsent(false);
        $agentDriveStoresService = $this->buildAgentDriveStoresService();
        $callProvenance = AgentToolCallProvenance::forEvalHarness(null);
        $agentDriveMounts = $agentDriveStoresService->findMountsOfCall($callProvenance);

        $namedMount = $agentDriveStoresService->findNamedMountOfCall($agentDriveMounts, $callProvenance, 'record-77');

        self::assertNull($namedMount->isOutwardWriteConsentRequired, 'an internal space is not decided');
        $namedMount->isOutwardVisible = true;
        self::assertSame(AgentDriveMount::MODE_WRITE_WITH_CONSENT, $namedMount->getEffectiveWriteMode(), 'a mount nobody decided asks, as before');
    }

    public function testReadOnlyMountsAndAnExplicitWriteWithConsentStayAsTheyAre(): void
    {
        $this->setOutwardWritesNeedConsent(false);
        $this->inMemoryAgentDriveStore->libraryMode = AgentDriveMount::MODE_READ_ONLY;
        $this->inMemoryAgentDriveStore->partnersMode = AgentDriveMount::MODE_WRITE_WITH_CONSENT;
        $this->inMemoryAgentDriveStore->partnersIsOutwardVisible = true;

        $agentDriveMounts = $this->buildAgentDriveStoresService()->findMountsOfCall(AgentToolCallProvenance::forEvalHarness(null));

        // a connected (external) drive is mounted read-only; its writes go through the connection's levels and gate
        self::assertSame(AgentDriveMount::MODE_READ_ONLY, $agentDriveMounts->findByMountName('library')->getEffectiveWriteMode());
        self::assertNull($agentDriveMounts->findByMountName('library')->isOutwardWriteConsentRequired);
        self::assertSame(AgentDriveMount::MODE_WRITE_WITH_CONSENT, $agentDriveMounts->findByMountName('partners')->getEffectiveWriteMode());
    }

    public function testTheConsequenceLineOfADriveWriteIsATextKeyWithTheSameEnglishLine(): void
    {
        $libraryMount = $this->findLibraryMount($this->buildAgentDriveStoresService());

        $consequenceLine = $libraryMount->buildWriteConsentConsequenceLine();
        $ownerConsentRequest = OwnerConsentRequest::forAction('createDriveFolder', 'createDriveFolder', 'create the folder Urkunden', $consequenceLine, 'createDriveFolder|Urkunden');

        self::assertSame('people of that space (partner users of World 31) see the change', $ownerConsentRequest->consequenceLine, 'the English line the stores wrote before');
        self::assertSame(OwnerConsentStepTexts::DRIVE_WRITE_AUDIENCE_CONSEQUENCE_LINE_MESSAGE, $ownerConsentRequest->consequenceText?->template);
        self::assertSame(['audience' => 'partner users of World 31'], $ownerConsentRequest->consequenceText?->replacements);

        $libraryMount->audienceDescription = null;
        self::assertSame('people of that space (outside the staff) see the change', $libraryMount->buildWriteConsentConsequenceLine()->render());
        self::assertSame(OwnerConsentStepTexts::DRIVE_WRITE_CONSEQUENCE_LINE_MESSAGE, $libraryMount->buildWriteConsentConsequenceLine()->template);
    }

    protected function buildAgentDriveStoresService(): AgentDriveStoresService
    {
        $agentDriveStoresService = new AgentDriveStoresService();
        $agentDriveStoresService->setAgentDriveStores([$this->inMemoryAgentDriveStore]);
        return $agentDriveStoresService;
    }

    protected function findLibraryMount(AgentDriveStoresService $agentDriveStoresService): AgentDriveMount
    {
        $libraryMount = $agentDriveStoresService->findMountsOfCall(AgentToolCallProvenance::forEvalHarness(null))->findByMountName('library');
        self::assertInstanceOf(AgentDriveMount::class, $libraryMount);
        return $libraryMount;
    }

    protected function copyPlanIntoLibrary(AgentDriveStoresService $agentDriveStoresService, OwnerConsentsService $ownerConsentsService): void
    {
        $saveRequestDto = new AgentDriveFileSaveRequestDto();
        $saveRequestDto->paths = ['reports/Plan.md'];
        $saveRequestDto->to = 'drivespaces/library/Plans';
        (new AgentFilesMCPPackage())->copyFiles($saveRequestDto, $agentDriveStoresService, new AgentFileTransfersService(), $ownerConsentsService, AgentToolCallProvenance::forEvalHarness(null));
    }

    /**
     * The application's own value of the setting, as an application sets it: `config/app/AI/drives.php` in an
     * application config root, read by `Config::getSetting()` (Core 3.60+, the application tier) and `Config::get()`
     */
    protected function setOutwardWritesNeedConsent(bool $outwardWritesNeedConsent): void
    {
        $this->temporaryApplicationConfigDirectory?->remove();
        $this->temporaryApplicationConfigDirectory = TemporaryApplicationConfigDirectory::create([
            'AI/drives' => ['outwardWritesNeedConsent' => $outwardWritesNeedConsent],
        ]);
        $settingValue = method_exists(Config::class, 'getSetting')
            ? Config::getSetting(AgentDriveStoresService::OUTWARD_WRITES_NEED_CONSENT_SETTING)
            : Config::get(AgentDriveStoresService::OUTWARD_WRITES_NEED_CONSENT_SETTING);
        self::assertSame($outwardWritesNeedConsent, $settingValue, 'the application config is read');
    }
}
