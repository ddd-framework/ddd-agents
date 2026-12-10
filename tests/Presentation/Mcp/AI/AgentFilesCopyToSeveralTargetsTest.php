<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\AI;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentReservation;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentVerdict;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\StepTexts\OwnerConsentStepTexts;
use DDD\Domain\AI\Entities\Drives\AgentDriveCopyOrder;
use DDD\Domain\AI\Entities\Drives\AgentDriveCopyOrders;
use DDD\Domain\AI\Entities\Drives\AgentDriveCopyTargetResult;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\MCPPackages\MCPPackageDocumentation;
use DDD\Domain\AI\Exceptions\Conversations\OwnerConsentMissingException;
use DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Domain\AI\Services\Drives\AgentFileTransfersService;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Libs\Config;
use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveFileSaveRequestDto;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\FailingAgentDriveSavePrecheck;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\InMemoryAgentDriveStore;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;

/**
 * `copyFiles` with several targets (`copies`): one owner consent step for every target that needs a yes, the targets
 * without one copied right away, a result per target, one failing or refused target never stopping the others, the
 * limits over all targets, the stored step carrying only the targets under it, and the single form unchanged.
 */
class AgentFilesCopyToSeveralTargetsTest extends IntegrationTestCase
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
        $this->inMemoryAgentDriveStore->referencesByPath['reports/Notes.md'] = 'drive/3';
        $this->agentDriveStoresService = new AgentDriveStoresService();
        $this->agentDriveStoresService->setAgentDriveStores([$this->inMemoryAgentDriveStore]);
    }

    /**
     * @param array<int, array{0: string[], 1: string}> $orders paths and target of each copy order
     */
    protected function buildRequest(array $orders): AgentDriveFileSaveRequestDto
    {
        $saveRequestDto = new AgentDriveFileSaveRequestDto();
        $saveRequestDto->copies = new AgentDriveCopyOrders();
        foreach ($orders as [$paths, $to]) {
            $agentDriveCopyOrder = AgentDriveCopyOrder::of($paths, $to);
            $saveRequestDto->copies->add($agentDriveCopyOrder);
        }
        return $saveRequestDto;
    }

    /** The library and the partners space take writes only with the owner's yes; each names who sees it */
    protected function mountTwoOutwardSpaces(): void
    {
        $this->inMemoryAgentDriveStore->libraryMode = AgentDriveMount::MODE_READ_WRITE;
        $this->inMemoryAgentDriveStore->libraryIsOutwardVisible = true;
        $this->inMemoryAgentDriveStore->libraryAudienceDescription = 'the customers of the library';
        $this->inMemoryAgentDriveStore->partnersMode = AgentDriveMount::MODE_READ_WRITE;
        $this->inMemoryAgentDriveStore->partnersIsOutwardVisible = true;
    }

    protected function copy(AgentDriveFileSaveRequestDto $saveRequestDto, OwnerConsentsService $ownerConsentsService, ?AgentToolCallProvenance $callProvenance = null)
    {
        return (new AgentFilesMCPPackage())->copyFiles(
            $saveRequestDto,
            $this->agentDriveStoresService,
            new AgentFileTransfersService(),
            $ownerConsentsService,
            $callProvenance ?? AgentToolCallProvenance::forEvalHarness(null)
        );
    }

    public function testTheSchemaOffersCopiesAsAListOfPathsAndATarget(): void
    {
        $schemaJson = (string)json_encode(MCPPackageDocumentation::createFromClassName(AgentFilesMCPPackage::class)->toObject(forPersistence: false));

        self::assertStringContainsString('"copies"', $schemaJson);
        self::assertStringNotContainsString('"elements"', $schemaJson, 'copies documents as a plain list, never as an object with elements');
        // the arguments reach the request DTO as the executor passes them: a synthetic request with a JSON body
        $toolArguments = ['copies' => [['paths' => ['reports/Plan.md'], 'to' => 'drivespaces/library/Plans']]];
        $saveRequestDto = new AgentDriveFileSaveRequestDto();
        $saveRequestDto->setPropertiesFromRequest(new Request($toolArguments, $toolArguments, $toolArguments, [], [], [], (string)json_encode($toolArguments)));
        self::assertSame(1, $saveRequestDto->copies?->count());
        self::assertSame(['reports/Plan.md'], $saveRequestDto->copies->first()->paths);
        self::assertSame('drivespaces/library/Plans', $saveRequestDto->copies->first()->to);
    }

    public function testATargetWithoutAYesIsCopiedAndTheOtherTargetPassesTheOneConsentStep(): void
    {
        $this->inMemoryAgentDriveStore->libraryMode = AgentDriveMount::MODE_READ_WRITE;
        $this->inMemoryAgentDriveStore->libraryIsOutwardVisible = true;
        $ownerConsentsService = $this->createMock(OwnerConsentsService::class);
        $ownerConsentsService->expects(self::once())->method('reserveOwnerConsentForStep')
            ->with(self::anything(), self::callback(static fn (OwnerConsentRequest $request): bool => $request->targetLine === 'copy reports/Notes.md into drivespaces/library/Plans (Library)'))
            ->willReturnCallback(static fn ($callProvenance, OwnerConsentRequest $request): OwnerConsentReservation => OwnerConsentReservation::ungated($request, OwnerConsentVerdict::ungated()));

        $saveResponse = $this->copy($this->buildRequest([
            [['reports/Plan.md'], 'projects/offer'],
            [['reports/Notes.md'], 'drivespaces/library/Plans'],
        ]), $ownerConsentsService);

        self::assertSame(['reports/Plan.md -> projects/offer/Plan.md', 'reports/Notes.md -> drivespaces/library/Plans/Notes.md'], $this->inMemoryAgentDriveStore->savedLines);
        self::assertSame(2, $saveResponse->targets?->count());
        self::assertSame([AgentDriveCopyTargetResult::STATUS_COPIED, AgentDriveCopyTargetResult::STATUS_COPIED], array_map(static fn (AgentDriveCopyTargetResult $result): string => $result->status, $saveResponse->targets->getElements()));
        self::assertSame(2, $saveResponse->files?->count());
        self::assertStringContainsString('→ drivespaces/library/Plans [COPIED]: Copied 1 file(s) into drivespaces/library/Plans.', $saveResponse->toLlmMarkdown());
    }

    public function testEveryTargetThatNeedsAYesIsListedInOneStepWithItsAudienceAndFileCount(): void
    {
        $this->mountTwoOutwardSpaces();
        $askedRequests = [];
        $ownerConsentsService = $this->createMock(OwnerConsentsService::class);
        $ownerConsentsService->expects(self::once())->method('reserveOwnerConsentForStep')
            ->willReturnCallback(static function ($callProvenance, OwnerConsentRequest $request) use (&$askedRequests): OwnerConsentReservation {
                $askedRequests[] = $request;
                return OwnerConsentReservation::notReserved($request, OwnerConsentVerdict::awaitingOwnerClick(77, true));
            });
        $callProvenance = AgentToolCallProvenance::forEvalHarness(null);
        $callProvenance->toolArguments = ['copies' => 'as the model sent them'];

        try {
            $this->copy($this->buildRequest([
                [['reports/Plan.md', 'reports/Notes.md'], 'drivespaces/library/Plans'],
                [['reports/Plan.md'], 'drivespaces/partners/Inbox'],
            ]), $ownerConsentsService, $callProvenance);
            self::fail('nothing ran: the call answers the gate refusal of the consent step');
        } catch (OwnerConsentMissingException $consentMissing) {
            self::assertStringStartsWith('NOT DONE YET', $consentMissing->getMessage());
            self::assertStringContainsString('do not call this tool again', $consentMissing->getMessage());
        }

        self::assertSame([], $this->inMemoryAgentDriveStore->savedLines);
        self::assertSame(
            'copy 3 file(s) into 2 places: drivespaces/library/Plans (Library): 2 file(s), seen by the customers of the library · drivespaces/partners/Inbox (Partners): 1 file(s), seen by the people of that space',
            $askedRequests[0]->targetLine
        );
        self::assertSame(OwnerConsentStepTexts::COPY_FILES_SEVERAL_TARGETS_LINE_MESSAGE, $askedRequests[0]->targetText?->template, 'the owner\'s screen translates the line by its text key');
        self::assertSame(OwnerConsentStepTexts::COPY_FILES_SEVERAL_TARGETS_CONSEQUENCE_LINE_MESSAGE, $askedRequests[0]->consequenceLine);
        self::assertSame(['copies' => 'as the model sent them'], $callProvenance->toolArguments, 'every target is under the step: the call\'s own arguments are stored');
    }

    public function testWhileTheStepWaitsTheOtherTargetsAreCopiedAndTheStepCarriesOnlyItsOwnTargets(): void
    {
        $this->mountTwoOutwardSpaces();
        $toolArgumentsWhileReserving = null;
        $ownerConsentsService = $this->createMock(OwnerConsentsService::class);
        $ownerConsentsService->expects(self::once())->method('reserveOwnerConsentForStep')
            ->willReturnCallback(static function (AgentToolCallProvenance $callProvenance, OwnerConsentRequest $request) use (&$toolArgumentsWhileReserving): OwnerConsentReservation {
                $toolArgumentsWhileReserving = $callProvenance->toolArguments;
                return OwnerConsentReservation::notReserved($request, OwnerConsentVerdict::awaitingOwnerClick(77, true));
            });
        $ownerConsentsService->expects(self::never())->method('markConsentUsed');
        $callProvenance = AgentToolCallProvenance::forEvalHarness(null);
        $callProvenance->toolArguments = ['copies' => 'as the model sent them'];

        $saveResponse = $this->copy($this->buildRequest([
            [['reports/Plan.md'], 'projects/offer'],
            [['reports/Notes.md'], 'drivespaces/library/Plans'],
            [['reports/Plan.md'], 'drivespaces/partners/Inbox'],
        ]), $ownerConsentsService, $callProvenance);

        self::assertSame(['reports/Plan.md -> projects/offer/Plan.md'], $this->inMemoryAgentDriveStore->savedLines);
        self::assertSame(
            ['copies' => [['paths' => ['reports/Notes.md'], 'to' => 'drivespaces/library/Plans'], ['paths' => ['reports/Plan.md'], 'to' => 'drivespaces/partners/Inbox']]],
            $toolArgumentsWhileReserving,
            'the owner\'s click runs only the targets under the step, never the copied one again'
        );
        self::assertSame(['copies' => 'as the model sent them'], $callProvenance->toolArguments);
        self::assertSame(
            [AgentDriveCopyTargetResult::STATUS_COPIED, AgentDriveCopyTargetResult::STATUS_WAITING_FOR_OWNER, AgentDriveCopyTargetResult::STATUS_WAITING_FOR_OWNER],
            array_map(static fn (AgentDriveCopyTargetResult $result): string => $result->status, $saveResponse->targets->getElements())
        );
        self::assertStringContainsString('NOT DONE YET for 2 target(s): drivespaces/library/Plans, drivespaces/partners/Inbox', (string)$saveResponse->note);
        self::assertStringContainsString('ONE step (#77)', (string)$saveResponse->note);
        self::assertStringContainsString('do NOT call copyFiles again for these targets', (string)$saveResponse->note);
    }

    public function testARefusedAndAFailingTargetNeverStopTheOthers(): void
    {
        $this->inMemoryAgentDriveStore->partnersMode = AgentDriveMount::MODE_READ_WRITE;
        $this->inMemoryAgentDriveStore->saveFailuresByMountName['partners'] = new RuntimeException('the store is down');
        $ownerConsentsService = $this->createMock(OwnerConsentsService::class);
        $ownerConsentsService->expects(self::never())->method('reserveOwnerConsentForStep');

        $saveResponse = $this->copy($this->buildRequest([
            [['reports/Plan.md'], 'drivespaces/library/Plans'],
            [['reports/Plan.md'], 'drivespaces/partners/Inbox'],
            [[], 'projects/offer'],
            [['reports/Notes.md'], 'projects/offer'],
        ]), $ownerConsentsService);

        self::assertSame(['reports/Notes.md -> projects/offer/Notes.md'], $this->inMemoryAgentDriveStore->savedLines);
        $targetResults = $saveResponse->targets->getElements();
        self::assertSame(AgentDriveCopyTargetResult::STATUS_REFUSED, $targetResults[0]->status);
        self::assertStringContainsString('read-only', $targetResults[0]->note);
        self::assertSame(AgentDriveCopyTargetResult::STATUS_FAILED, $targetResults[1]->status);
        self::assertSame(AgentDriveCopyTargetResult::STATUS_REFUSED, $targetResults[2]->status);
        self::assertStringContainsString('needs `paths`', $targetResults[2]->note);
        self::assertSame(AgentDriveCopyTargetResult::STATUS_COPIED, $targetResults[3]->status);
        self::assertStringStartsWith('Copied 1 file(s) in 4 target(s): 1 copied, 0 with nothing copied, 2 refused, 0 waiting for the owner, 1 failed.', (string)$saveResponse->note);
    }

    public function testTheLimitsHoldOverAllTargets(): void
    {
        $ownerConsentsService = $this->createMock(OwnerConsentsService::class);
        $elevenOrders = array_fill(0, AgentFileTransfersService::MAXIMUM_COPY_TARGETS + 1, [['reports/Plan.md'], 'projects/offer']);
        try {
            $this->copy($this->buildRequest($elevenOrders), $ownerConsentsService);
            self::fail('more targets than one call takes');
        } catch (BadRequestException $tooManyTargets) {
            self::assertStringContainsString('at most 10', $tooManyTargets->getMessage());
        }

        for ($fileNumber = 1; $fileNumber <= 101; $fileNumber++) {
            $this->inMemoryAgentDriveStore->referencesByPath['bulk/File' . $fileNumber . '.md'] = 'drive/b' . $fileNumber;
        }
        $bulkPaths = array_map(static fn (int $fileNumber): string => 'bulk/File' . $fileNumber . '.md', range(1, 101));
        try {
            $this->copy($this->buildRequest([[$bulkPaths, 'projects/a'], [$bulkPaths, 'projects/b']]), $ownerConsentsService);
            self::fail('202 files over two targets pass the cap of one call');
        } catch (BadRequestException $tooManyFiles) {
            self::assertStringContainsString('202 files and empty folders over all targets; one copy takes at most 200', $tooManyFiles->getMessage());
        }
        self::assertSame([], $this->inMemoryAgentDriveStore->savedLines, 'above a limit nothing starts');
    }

    public function testAFailureWhilePlanningOrPrecheckingATargetFailsOnlyThatTarget(): void
    {
        $this->mountTwoOutwardSpaces();
        $this->inMemoryAgentDriveStore->findFailuresByPath['reports/Broken.md'] = new RuntimeException('the index is down');
        $failingAgentDriveSavePrecheck = new FailingAgentDriveSavePrecheck();
        $failingAgentDriveSavePrecheck->failuresByMountName['partners'] = new RuntimeException('the flow rule is down');
        $this->agentDriveStoresService->setAgentDriveSavePrechecks([$failingAgentDriveSavePrecheck]);
        $ownerConsentsService = $this->createMock(OwnerConsentsService::class);
        $ownerConsentsService->expects(self::never())->method('reserveOwnerConsentForStep');

        $saveResponse = $this->copy($this->buildRequest([
            [['reports/Broken.md'], 'projects/a'],
            [['reports/Plan.md'], 'drivespaces/partners/Inbox'],
            [['reports/Notes.md'], 'projects/offer'],
        ]), $ownerConsentsService);

        self::assertSame(['reports/Notes.md -> projects/offer/Notes.md'], $this->inMemoryAgentDriveStore->savedLines);
        self::assertSame(
            [AgentDriveCopyTargetResult::STATUS_FAILED, AgentDriveCopyTargetResult::STATUS_FAILED, AgentDriveCopyTargetResult::STATUS_COPIED],
            array_map(static fn (AgentDriveCopyTargetResult $result): string => $result->status, $saveResponse->targets->getElements())
        );
        self::assertSame('drivespaces/partners/Inbox', $saveResponse->targets->getElements()[1]->targetPath);
        self::assertStringStartsWith('Copied 1 file(s) in 3 target(s): 1 copied, 0 with nothing copied, 0 refused, 0 waiting for the owner, 2 failed.', (string)$saveResponse->note);
    }

    public function testACopyThatFailsUnderTheOwnersYesUsesTheYes(): void
    {
        $this->mountTwoOutwardSpaces();
        $this->inMemoryAgentDriveStore->saveFailuresByMountName['library'] = new RuntimeException('the store is down');
        $ownerConsentsService = $this->createMock(OwnerConsentsService::class);
        $ownerConsentsService->expects(self::once())->method('reserveOwnerConsentForStep')
            ->willReturnCallback(static fn ($callProvenance, OwnerConsentRequest $request): OwnerConsentReservation => OwnerConsentReservation::ungated($request, OwnerConsentVerdict::ungated()));
        $ownerConsentsService->expects(self::once())->method('markConsentUsed');
        $ownerConsentsService->expects(self::never())->method('releaseConsent');

        $saveResponse = $this->copy($this->buildRequest([
            [['reports/Plan.md'], 'projects/offer'],
            [['reports/Notes.md'], 'drivespaces/library/Plans'],
        ]), $ownerConsentsService);

        self::assertSame(
            [AgentDriveCopyTargetResult::STATUS_COPIED, AgentDriveCopyTargetResult::STATUS_FAILED],
            array_map(static fn (AgentDriveCopyTargetResult $result): string => $result->status, $saveResponse->targets->getElements()),
            'the outcome of the failed write is unknown: the yes counts as used, never released for a second write'
        );
    }

    public function testAStepRefusedUnderAMandateIsReportedAsRefusedAndNotAsWaiting(): void
    {
        $this->mountTwoOutwardSpaces();
        $ownerConsentsService = $this->createMock(OwnerConsentsService::class);
        $ownerConsentsService->expects(self::once())->method('reserveOwnerConsentForStep')
            ->willReturnCallback(static fn ($callProvenance, OwnerConsentRequest $request): OwnerConsentReservation => OwnerConsentReservation::notReserved(
                $request,
                OwnerConsentVerdict::refusedUnderMandate(5, 'drive.copy', 'Copies into outward spaces are not taken on its own here.')
            ));
        $ownerConsentsService->expects(self::never())->method('markConsentUsed');

        $saveResponse = $this->copy($this->buildRequest([
            [['reports/Plan.md'], 'projects/offer'],
            [['reports/Notes.md'], 'drivespaces/library/Plans'],
            [['reports/Plan.md'], 'drivespaces/partners/Inbox'],
        ]), $ownerConsentsService);

        self::assertSame(['reports/Plan.md -> projects/offer/Plan.md'], $this->inMemoryAgentDriveStore->savedLines);
        $targetResults = $saveResponse->targets->getElements();
        self::assertSame(
            [AgentDriveCopyTargetResult::STATUS_COPIED, AgentDriveCopyTargetResult::STATUS_REFUSED, AgentDriveCopyTargetResult::STATUS_REFUSED],
            array_map(static fn (AgentDriveCopyTargetResult $result): string => $result->status, $targetResults)
        );
        self::assertStringContainsString('Copies into outward spaces are not taken on its own here.', $targetResults[1]->note);
        $note = (string)$saveResponse->note;
        self::assertStringContainsString('2 refused, 0 waiting for the owner', $note);
        self::assertStringContainsString('REFUSED for 2 target(s): drivespaces/library/Plans, drivespaces/partners/Inbox', $note);
        self::assertStringContainsString('Do not retry', $note);
        self::assertStringNotContainsString('call copyFiles again', $note, 'a refused step is never called again');
        self::assertStringNotContainsString('pass exactly these targets', $note);
    }

    public function testAStepOutsideTheScheduleOrderWithNothingElseToRunIsRefusedWithItsReason(): void
    {
        $this->mountTwoOutwardSpaces();
        $ownerConsentsService = $this->createMock(OwnerConsentsService::class);
        $ownerConsentsService->method('reserveOwnerConsentForStep')
            ->willReturnCallback(static fn ($callProvenance, OwnerConsentRequest $request): OwnerConsentReservation => OwnerConsentReservation::notReserved(
                $request,
                OwnerConsentVerdict::notCoveredByOrder('drive.copy', 9, 'the order covers no copies to partners')
            ));

        try {
            $this->copy($this->buildRequest([
                [['reports/Notes.md'], 'drivespaces/library/Plans'],
                [['reports/Plan.md'], 'drivespaces/partners/Inbox'],
                [[], 'projects/offer'],
            ]), $ownerConsentsService);
            self::fail('nothing ran: the call answers the refusal');
        } catch (OwnerConsentMissingException $consentMissing) {
            self::assertStringContainsString('the order covers no copies to partners', $consentMissing->getMessage());
            self::assertStringContainsString('Do not retry it in this run', $consentMissing->getMessage());
            self::assertSame(1, substr_count($consentMissing->getMessage(), '[REFUSED]'), 'only the target outside the step is listed as another target');
        }
        self::assertSame([], $this->inMemoryAgentDriveStore->savedLines);
    }

    public function testEntriesWithTheSameTargetAreMergedAndCopiedOnce(): void
    {
        $ownerConsentsService = $this->createMock(OwnerConsentsService::class);
        $ownerConsentsService->expects(self::never())->method('reserveOwnerConsentForStep');

        $saveResponse = $this->copy($this->buildRequest([
            [['reports/Plan.md'], 'projects/offer'],
            [['reports/Notes.md', 'reports/Plan.md'], ' projects//offer/ '],
        ]), $ownerConsentsService);

        self::assertSame(['reports/Plan.md -> projects/offer/Plan.md', 'reports/Notes.md -> projects/offer/Notes.md'], $this->inMemoryAgentDriveStore->savedLines);
        self::assertSame(1, $saveResponse->targets?->count());
        self::assertSame(2, $saveResponse->targets->first()->copiedCount);
        self::assertStringContainsString('1 entry of `copies` named a target of another entry and were merged into it', (string)$saveResponse->note);

        // the cap counts the merged target: 30 files named twice for one target are 30 files
        for ($fileNumber = 1; $fileNumber <= 30; $fileNumber++) {
            $this->inMemoryAgentDriveStore->referencesByPath['bulk/File' . $fileNumber . '.md'] = 'drive/b' . $fileNumber;
        }
        $bulkPaths = array_map(static fn (int $fileNumber): string => 'bulk/File' . $fileNumber . '.md', range(1, 30));
        $bulkResponse = $this->copy($this->buildRequest([[$bulkPaths, 'projects/a'], [$bulkPaths, 'projects/a/']]), $ownerConsentsService);
        self::assertSame(30, $bulkResponse->targets->first()->copiedCount);
    }

    public function testCopiesAndTheSingleFormAreNeverMixed(): void
    {
        $saveRequestDto = $this->buildRequest([[['reports/Plan.md'], 'projects/offer']]);
        $saveRequestDto->paths = ['reports/Notes.md'];

        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('either `copies`');
        $this->copy($saveRequestDto, $this->createMock(OwnerConsentsService::class));
    }
}
