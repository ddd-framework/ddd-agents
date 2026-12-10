<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\AI;

use DDD\Domain\AI\Services\Drives\AgentFileTransfersService;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\MCPPackages\MCPPackageDocumentation;
use DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Libs\Config;
use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveFileSaveRequestDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveFilesShowRequestDto;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetDelivery;
use DDD\Domain\AI\Entities\Conversations\Widgets\DriveFilesConversationWidget;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveFilesListRequestDto;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\InMemoryAgentDriveStore;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\RefusingAgentDriveSavePrecheck;
use DDD\Tests\Agents\Support\UnitTestCase;

/** The drive tools: schema, listing without download, the mounts, and the write modes of copyFiles */
class AgentFilesMCPPackageTest extends UnitTestCase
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

    public function testTheSchemaBuildsAndExposesTheEightTools(): void
    {
        $packageDocumentation = MCPPackageDocumentation::createFromClassName(AgentFilesMCPPackage::class);
        $toolNames = [];
        foreach ($packageDocumentation->functions as $toolDocumentation) {
            $toolNames[] = $toolDocumentation->name;
        }
        sort($toolNames);
        self::assertSame(['copyFiles', 'findFiles', 'listFiles', 'readDocument', 'readDocuments', 'showFiles', 'showImages', 'viewDocumentPages', 'viewImages'], $toolNames);
        self::assertSame('agent.files', $packageDocumentation->name);
        self::assertStringNotContainsString('array<', (string)json_encode($packageDocumentation->toObject(forPersistence: false)));
    }

    public function testTheSkillSendsASumOverAConnectedDriveToReadDocuments(): void
    {
        $skillText = (string)file_get_contents(dirname(__DIR__, 4) . '/config/app/AI/Skills/Agent/Files.md');
        self::assertSame(1, preg_match('/^decisionCriteria: "(.*)"$/m', $skillText, $criteriaMatch));
        self::assertStringContainsString('A sum over connected-drive files: readDocuments, not the sandbox.', $criteriaMatch[1], 'jev invoiceTotals picked Agent.Sandbox.Shell (2026-11-29)');
        self::assertLessThanOrEqual(200, strlen($criteriaMatch[1]), 'a root skill criteria line stays one line of at most 200 characters');
        $bodyText = (string)preg_replace('/\s+/', ' ', $skillText);
        self::assertStringContainsString('Several files of a connected drive (`external/<id>`, a Google Drive mount) in ONE call: `readDocuments`', $bodyText);
    }

    public function testAFolderAndTheMountsAreListedWithoutContent(): void
    {
        $agentDriveMCPPackage = new AgentFilesMCPPackage();
        $listRequestDto = new AgentDriveFilesListRequestDto();
        $listRequestDto->path = 'drivespaces/library/Brand';

        $listing = $agentDriveMCPPackage->listFiles($listRequestDto, $this->agentDriveStoresService, AgentToolCallProvenance::forEvalHarness(null));

        self::assertStringContainsString('drivespaces/library/Brand/Logo.svg · 2 KB · v1 · drive/2', $listing->toLlmMarkdown());

        $listRequestDto->path = 'drivespaces';
        $mountsListing = $agentDriveMCPPackage->listFiles($listRequestDto, $this->agentDriveStoresService, AgentToolCallProvenance::forEvalHarness(null));
        self::assertStringContainsString('mount drivespaces/library · internal · read-only', $mountsListing->toLlmMarkdown());
    }

    public function testAFolderIsShownAsACardRow(): void
    {
        $shownWidgets = [];
        $aIConversationMessagesService = $this->createMock(AIConversationMessagesService::class);
        $aIConversationMessagesService->method('appendWidget')->willReturnCallback(
            function ($agentToolCallProvenance, $conversationWidget) use (&$shownWidgets) {
                $shownWidgets[] = $conversationWidget;
                return ConversationWidgetDelivery::noChat();
            }
        );
        $this->inMemoryAgentDriveStore->referencesByPath['drivespaces/library/Brand'] = 'drive/3';
        $this->inMemoryAgentDriveStore->folderPaths = ['drivespaces/library/Brand'];
        $showRequestDto = new AgentDriveFilesShowRequestDto();
        $showRequestDto->paths = ['drivespaces/library/Brand'];

        $showResponse = (new AgentFilesMCPPackage())->showFiles($showRequestDto, $this->agentDriveStoresService, $aIConversationMessagesService, AgentToolCallProvenance::forEvalHarness(null));

        self::assertSame(1, $showResponse->files->count());
        self::assertTrue($showResponse->files->first()->isFolder);
        self::assertCount(1, $shownWidgets);
        self::assertInstanceOf(DriveFilesConversationWidget::class, $shownWidgets[0]);
        self::assertCount(1, $shownWidgets[0]->references);
    }

    public function testShowFilesStatesOnlyFactsInItsResultAndGivesItsGuidanceAsThePlatformNote(): void
    {
        $aIConversationMessagesService = $this->createMock(AIConversationMessagesService::class);
        $aIConversationMessagesService->method('appendWidget')->willReturn(ConversationWidgetDelivery::written(new AIConversationMessage()));
        $showRequestDto = new AgentDriveFilesShowRequestDto();
        $showRequestDto->paths = ['drivespaces/library/Brand/Logo.svg', 'drivespaces/library/Missing.pdf'];

        $showResponse = (new AgentFilesMCPPackage())->showFiles($showRequestDto, $this->agentDriveStoresService, $aIConversationMessagesService, AgentToolCallProvenance::forEvalHarness(null));

        // the screened text is the result alone: the tool's own instruction to the model got a shown card removed
        $resultMarkdown = $showResponse->toLlmMarkdown();
        self::assertStringStartsWith(AgentFilesMCPPackage::SHOW_FILES_SHOWN_LINE, $resultMarkdown);
        self::assertStringContainsString('drivespaces/library/Brand/Logo.svg', $resultMarkdown);
        self::assertStringContainsString('not saved: drivespaces/library/Missing.pdf: not found', $resultMarkdown);
        self::assertStringNotContainsString('Write one short line', $resultMarkdown);
        self::assertStringNotContainsString('do not list', $resultMarkdown);
        self::assertSame(AgentFilesMCPPackage::SHOW_FILES_GUIDANCE_LINE, $showResponse->buildPlatformNoteForModel());
    }

    public function testShowFilesWithoutAChatGivesTheDictationNoteAsThePlatformNote(): void
    {
        $aIConversationMessagesService = $this->createMock(AIConversationMessagesService::class);
        $aIConversationMessagesService->method('appendWidget')->willReturn(ConversationWidgetDelivery::delegationChild());
        $showRequestDto = new AgentDriveFilesShowRequestDto();
        $showRequestDto->paths = ['drivespaces/library/Brand/Logo.svg'];

        $showResponse = (new AgentFilesMCPPackage())->showFiles($showRequestDto, $this->agentDriveStoresService, $aIConversationMessagesService, AgentToolCallProvenance::forEvalHarness(null));

        $resultMarkdown = $showResponse->toLlmMarkdown();
        self::assertStringStartsWith(AgentFilesMCPPackage::SHOW_FILES_NOT_WRITTEN_LINE, $resultMarkdown);
        self::assertStringNotContainsString('```widget', $resultMarkdown, 'the block to put into the result is guidance, not the result');
        $platformNote = (string)$showResponse->buildPlatformNoteForModel();
        self::assertStringContainsString('delegated sub-task', $platformNote);
        self::assertStringContainsString('```widget', $platformNote);
        self::assertStringNotContainsString(AgentFilesMCPPackage::SHOW_FILES_GUIDANCE_LINE, $platformNote, 'no card was shown: nothing to write "one short line" about');
    }

    public function testAReadOnlyMountRefusesTheCopy(): void
    {
        $agentDriveMCPPackage = new AgentFilesMCPPackage();
        $saveRequestDto = new AgentDriveFileSaveRequestDto();
        $saveRequestDto->paths = ['reports/Plan.md'];
        $saveRequestDto->to = 'drivespaces/library/Brand';

        $this->expectException(ForbiddenException::class);
        $agentDriveMCPPackage->copyFiles($saveRequestDto, $this->agentDriveStoresService, new AgentFileTransfersService(), $this->createMock(OwnerConsentsService::class), AgentToolCallProvenance::forEvalHarness(null));
    }

    public function testAnInternalReadWriteMountCopiesWithoutConsent(): void
    {
        $this->inMemoryAgentDriveStore->libraryMode = AgentDriveMount::MODE_READ_WRITE;
        $ownerConsentsService = $this->createMock(OwnerConsentsService::class);
        $ownerConsentsService->expects(self::never())->method('requireOwnerConsentForStep');
        $saveRequestDto = new AgentDriveFileSaveRequestDto();
        $saveRequestDto->paths = ['reports/Plan.md'];
        $saveRequestDto->to = 'drivespaces/library/Plans';

        $saveResponse = (new AgentFilesMCPPackage())->copyFiles($saveRequestDto, $this->agentDriveStoresService, new AgentFileTransfersService(), $ownerConsentsService, AgentToolCallProvenance::forEvalHarness(null));

        self::assertSame(['reports/Plan.md -> drivespaces/library/Plans/Plan.md'], $this->inMemoryAgentDriveStore->savedLines);
        self::assertStringStartsWith('Copied 1 file(s) into drivespaces/library/Plans.', $saveResponse->toLlmMarkdown());
    }

    public function testAnOutwardVisibleMountAsksForConsentFirst(): void
    {
        $this->inMemoryAgentDriveStore->libraryMode = AgentDriveMount::MODE_READ_WRITE;
        $this->inMemoryAgentDriveStore->libraryIsOutwardVisible = true;
        $ownerConsentsService = $this->createMock(OwnerConsentsService::class);
        $ownerConsentsService->expects(self::once())->method('requireOwnerConsentForStep')
            ->willThrowException(new ForbiddenException('not confirmed'));
        $saveRequestDto = new AgentDriveFileSaveRequestDto();
        $saveRequestDto->paths = ['reports/Plan.md'];
        $saveRequestDto->to = 'drivespaces/library/Plans';

        try {
            (new AgentFilesMCPPackage())->copyFiles($saveRequestDto, $this->agentDriveStoresService, new AgentFileTransfersService(), $ownerConsentsService, AgentToolCallProvenance::forEvalHarness(null));
            self::fail('the copy must wait for the consent');
        } catch (ForbiddenException) {
        }
        self::assertSame([], $this->inMemoryAgentDriveStore->savedLines);
    }

    public function testASourceTheStoreRefusesAnywayIsNeverPutToTheOwner(): void
    {
        $this->inMemoryAgentDriveStore->libraryMode = AgentDriveMount::MODE_READ_WRITE;
        $this->inMemoryAgentDriveStore->libraryIsOutwardVisible = true;
        $refusingAgentDriveSavePrecheck = new RefusingAgentDriveSavePrecheck();
        $refusingAgentDriveSavePrecheck->reasonsBySourceArgument = ['reports/Plan.md' => 'a person\'s own file stays where it is'];
        $this->agentDriveStoresService->setAgentDriveSavePrechecks([$refusingAgentDriveSavePrecheck]);
        $ownerConsentsService = $this->createMock(OwnerConsentsService::class);
        $ownerConsentsService->expects(self::never())->method('requireOwnerConsentForStep');
        $saveRequestDto = new AgentDriveFileSaveRequestDto();
        $saveRequestDto->paths = ['reports/Plan.md'];
        $saveRequestDto->to = 'drivespaces/library/Plans';

        $saveResponse = (new AgentFilesMCPPackage())->copyFiles($saveRequestDto, $this->agentDriveStoresService, new AgentFileTransfersService(), $ownerConsentsService, AgentToolCallProvenance::forEvalHarness(null));

        self::assertSame(['reports/Plan.md: a person\'s own file stays where it is'], $saveResponse->refusedLines);
        self::assertSame('Nothing was copied.', $saveResponse->note);
        self::assertSame([], $this->inMemoryAgentDriveStore->savedLines);
    }

    public function testTheConsentNamesOnlyTheSourcesThatCanBeCopied(): void
    {
        $this->inMemoryAgentDriveStore->libraryMode = AgentDriveMount::MODE_READ_WRITE;
        $this->inMemoryAgentDriveStore->libraryIsOutwardVisible = true;
        $this->inMemoryAgentDriveStore->referencesByPath['reports/Notes.md'] = 'drive/notes';
        $refusingAgentDriveSavePrecheck = new RefusingAgentDriveSavePrecheck();
        $refusingAgentDriveSavePrecheck->reasonsBySourceArgument = ['reports/Notes.md' => 'kept out by the flow rule'];
        $this->agentDriveStoresService->setAgentDriveSavePrechecks([$refusingAgentDriveSavePrecheck]);
        $ownerConsentsService = $this->createMock(OwnerConsentsService::class);
        $ownerConsentsService->expects(self::once())->method('requireOwnerConsentForStep')
            ->with(self::anything(), self::callback(static fn (OwnerConsentRequest $request): bool => !str_contains($request->targetLine, 'Notes.md') && str_contains($request->targetLine, 'Plan.md')))
            ->willThrowException(new ForbiddenException('not confirmed'));
        $saveRequestDto = new AgentDriveFileSaveRequestDto();
        $saveRequestDto->paths = ['reports/Plan.md', 'reports/Notes.md'];
        $saveRequestDto->to = 'drivespaces/library/Plans';

        $this->expectException(ForbiddenException::class);
        (new AgentFilesMCPPackage())->copyFiles($saveRequestDto, $this->agentDriveStoresService, new AgentFileTransfersService(), $ownerConsentsService, AgentToolCallProvenance::forEvalHarness(null));
    }
}
