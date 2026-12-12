<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\AI;

use DDD\Domain\AI\Services\Drives\AgentFileTransfersService;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolParallelSafe;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallExecutionService;
use DDD\Domain\AI\Entities\Drives\AgentDriveSkippedConnectionDrive;
use DDD\Domain\AI\Entities\Drives\AgentDriveSkippedConnectionDrives;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetDelivery;
use DDD\Domain\AI\Entities\Conversations\Widgets\DriveFilesConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\ImageGalleryConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\MCPPackages\ToolCallImageStore;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultImage;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallImageStoreService;
use DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Domain\AI\Services\Documents\AgentDocumentTextExtractionService;
use DDD\Domain\AI\Services\Drives\AgentDriveFindService;
use DDD\Domain\AI\Entities\Drives\AgentDriveFile;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindRequest;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindResult;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Services\Drives\AgentDriveFileFinder;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveFilesFindRequestDto;
use DDD\Domain\AI\Services\Drives\AgentFilePicturesService;
use DDD\Domain\AI\Services\Drives\FileSourcesAgentDriveStoreService;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Common\Entities\Files\Sources\FileAudience;
use DDD\Domain\Common\Services\Files\FileSourcesService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Libs\Config;
use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveFileSaveRequestDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveFilesListRequestDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveFilesShowRequestDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveImagesShowRequestDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveImagesViewRequestDto;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\TieredAgentToolCallImageStoreServiceDouble;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\ToolPictureFixtures;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\ArrayFileSource;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\InMemoryAgentDriveStore;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The drive tools with files of other file sources: a reference (`media/901`) is copied into a drive by the target
 * store, shown as a card of the store `files`, never listed, and looked at through viewImages, whose pictures name
 * the tool picture store `files`.
 */
class AgentDriveFileSourceToolsTest extends IntegrationTestCase
{
    protected ArrayFileSource $mediaSource;

    protected InMemoryAgentDriveStore $inMemoryAgentDriveStore;

    protected AgentDriveStoresService $agentDriveStoresService;

    protected FileSourcesService $fileSourcesService;

    protected function setUp(): void
    {
        parent::setUp();
        if (Config::getSetting('Base.LazyLoad.defaultRepoType') === null) {
            LazyLoadRepo::setDafaultRepoType(LazyLoadRepo::DB);
        }
        $this->mediaSource = new ArrayFileSource('media');
        $this->mediaSource->addFile('901', 'logo-acme-901.png', 'image/png', (string)base64_decode(ToolPictureFixtures::buildPngBase64(800, 400)), FileAudience::PUBLIC);
        $this->mediaSource->addFile('902', 'customer <photo>.jpg', 'image/jpeg', (string)base64_decode(ToolPictureFixtures::buildJpegBase64(640, 480)), FileAudience::PERSONAL, true);
        $this->mediaSource->addFile('903', 'Angebot.pdf', 'application/pdf', '%PDF-1.4');
        $driveSource = new ArrayFileSource('drive');
        $driveSource->addFile('2', 'Logo.png', 'image/png', (string)base64_decode(ToolPictureFixtures::buildPngBase64(100, 100)));
        $this->fileSourcesService = new FileSourcesService();
        $this->fileSourcesService->setFileSources([$this->mediaSource, $driveSource]);
        $this->replaceService(FileSourcesService::class, $this->fileSourcesService);
        $this->replaceService(AgentToolCallImageStoreService::class, TieredAgentToolCallImageStoreServiceDouble::withTiers(true, true, null));
        $this->inMemoryAgentDriveStore = new InMemoryAgentDriveStore();
        $this->agentDriveStoresService = new AgentDriveStoresService();
        $this->agentDriveStoresService->setAgentDriveStores([$this->inMemoryAgentDriveStore, new FileSourcesAgentDriveStoreService()]);
        $this->replaceService(AgentDriveStoresService::class, $this->agentDriveStoresService);
    }

    public function testAMediaItemIsHandedToTheTargetStoreForTheCopy(): void
    {
        $ownerConsentsService = $this->createMock(OwnerConsentsService::class);
        $ownerConsentsService->expects(self::never())->method('requireOwnerConsentForStep');
        $saveRequestDto = new AgentDriveFileSaveRequestDto();
        $saveRequestDto->paths = ['media/901', 'reports/Plan.md'];
        $saveRequestDto->to = 'presentations/acme/assets';

        $saveResponse = (new AgentFilesMCPPackage())->copyFiles($saveRequestDto, $this->agentDriveStoresService, new AgentFileTransfersService(), $ownerConsentsService, AgentToolCallProvenance::forEvalHarness(null));

        self::assertSame(
            ['media/901 -> presentations/acme/assets/901', 'reports/Plan.md -> presentations/acme/assets/Plan.md'],
            $this->inMemoryAgentDriveStore->savedLines
        );
        self::assertStringStartsWith('Copied 2 file(s) into presentations/acme/assets.', $saveResponse->toLlmMarkdown());
    }

    public function testAFileSourceIsNeverTheTargetOfACopy(): void
    {
        $saveRequestDto = new AgentDriveFileSaveRequestDto();
        $saveRequestDto->paths = ['reports/Plan.md'];
        $saveRequestDto->to = 'media/901';
        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('`to` must be a folder path');
        (new AgentFilesMCPPackage())->copyFiles($saveRequestDto, $this->agentDriveStoresService, new AgentFileTransfersService(), $this->createMock(OwnerConsentsService::class), AgentToolCallProvenance::forEvalHarness(null));
    }

    public function testFilesOfASourceAreShownAsACardOfTheStoreFilesAndNeverListed(): void
    {
        $shownWidgets = [];
        $aIConversationMessagesService = $this->createMock(AIConversationMessagesService::class);
        $aIConversationMessagesService->method('appendWidget')->willReturnCallback(
            function ($agentToolCallProvenance, $conversationWidget) use (&$shownWidgets) {
                $shownWidgets[] = $conversationWidget;
                return ConversationWidgetDelivery::noChat();
            }
        );
        $showRequestDto = new AgentDriveFilesShowRequestDto();
        $showRequestDto->paths = ['media/901', 'reports/Plan.md', 'media/404'];

        $showResponse = (new AgentFilesMCPPackage())->showFiles($showRequestDto, $this->agentDriveStoresService, $aIConversationMessagesService, AgentToolCallProvenance::forEvalHarness(null));

        self::assertSame(2, $showResponse->files->count());
        self::assertSame(['media/404: not found'], $showResponse->refusedLines);
        self::assertCount(2, $shownWidgets);
        $widgetReferencesByStore = [];
        foreach ($shownWidgets as $shownWidget) {
            self::assertInstanceOf(DriveFilesConversationWidget::class, $shownWidget);
            $widgetReferencesByStore[$shownWidget->store] = $shownWidget->references;
        }
        self::assertSame(['media/901'], $widgetReferencesByStore['files']);
        self::assertSame(['drive/1'], $widgetReferencesByStore[InMemoryAgentDriveStore::STORE_NAME]);

        $listRequestDto = new AgentDriveFilesListRequestDto();
        $listRequestDto->path = 'media/901';
        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('has no folders to list');
        (new AgentFilesMCPPackage())->listFiles($listRequestDto, $this->agentDriveStoresService, AgentToolCallProvenance::forEvalHarness(null));
    }

    /**
     * showImages writes the gallery for the OWNER: the pictures in the order given with their letters, file names and
     * captions, four large and the rest behind "more", the pick asked for; a file that is no picture, an SVG (no preview
     * in the gallery), a picture of a connected drive (no file source reference) and a file the caller cannot read are
     * left out with the reason, read as showFiles reads them.
     */
    public function testShowImagesWritesTheGalleryForTheOwnerAndLeavesOutWhatItCannotShow(): void
    {
        $this->inMemoryAgentDriveStore->referencesByPath['drivespaces/library/Brand/Photo.png'] = 'external/77';
        $shownWidgets = [];
        $aIConversationMessagesService = $this->createMock(AIConversationMessagesService::class);
        $aIConversationMessagesService->method('appendWidget')->willReturnCallback(
            function ($agentToolCallProvenance, $conversationWidget) use (&$shownWidgets) {
                $shownWidgets[] = $conversationWidget;
                return ConversationWidgetDelivery::written(new AIConversationMessage());
            }
        );
        $showRequestDto = new AgentDriveImagesShowRequestDto();
        $showRequestDto->files = ['media/902', 'media/903', 'media/901', 'drivespaces/library/Brand/Logo.svg', 'drivespaces/library/Brand/Photo.png', 'media/404'];
        $showRequestDto->captions = ['from the footer', '', 'from the header'];
        $showRequestDto->selection = AgentDriveImagesShowRequestDto::SELECTION_ONE;
        $showRequestDto->name = 'logo-candidates';
        $showRequestDto->title = 'Which logo?';

        $showResponse = (new AgentFilesMCPPackage())->showImages($showRequestDto, $this->agentDriveStoresService, $this->fileSourcesService, $aIConversationMessagesService, AgentToolCallProvenance::forEvalHarness(null));

        self::assertCount(1, $shownWidgets);
        $imageGallery = $shownWidgets[0];
        self::assertInstanceOf(ImageGalleryConversationWidget::class, $imageGallery);
        self::assertSame([
            ['reference' => 'media/902', 'label' => 'customer <photo>.jpg', 'caption' => 'from the footer'],
            ['reference' => 'media/901', 'label' => 'logo-acme-901.png', 'caption' => 'from the header'],
        ], $imageGallery->files);
        self::assertSame(ImageGalleryConversationWidget::LAYOUT_LARGE, $imageGallery->layout);
        self::assertSame('one', $imageGallery->selection);
        self::assertSame('logo-candidates', $imageGallery->name);
        self::assertSame('Which logo?', $imageGallery->title);
        self::assertTrue($imageGallery->awaitsOwnerInput());
        self::assertStringContainsString('"layout":"large"', $imageGallery->buildWidgetBlock());

        $resultText = $showResponse->toLlmMarkdown();
        self::assertStringStartsWith('Shown to the owner as a picture gallery in the chat: A = media/902, B = media/901. The owner is asked to pick one.', $resultText);
        self::assertStringContainsString('NOT shown: media/903: no picture (application/pdf); show it with showFiles.', $resultText);
        self::assertStringContainsString('NOT shown: drivespaces/library/Brand/Logo.svg: the gallery shows no preview of this kind of picture (Logo.svg); show it with showFiles', $resultText);
        self::assertStringContainsString('NOT shown: drivespaces/library/Brand/Photo.png: the owner\'s chat cannot load this picture here (a file of a connected drive); copy it into the own drive with copyFiles', $resultText);
        self::assertStringContainsString('NOT shown: media/404: ', $resultText);
        self::assertSame(sprintf(AgentFilesMCPPackage::SHOW_IMAGES_PICK_GUIDANCE_LINE, 'one picture'), $showResponse->buildPlatformNoteForModel());
    }

    public function testShowImagesWithoutAPickAsksForOneLineAndRefusesAGalleryOfNothing(): void
    {
        $aIConversationMessagesService = $this->createMock(AIConversationMessagesService::class);
        $aIConversationMessagesService->method('appendWidget')->willReturn(ConversationWidgetDelivery::written(new AIConversationMessage()));
        $showRequestDto = new AgentDriveImagesShowRequestDto();
        $showRequestDto->files = ['media/901'];
        $showResponse = (new AgentFilesMCPPackage())->showImages($showRequestDto, $this->agentDriveStoresService, $this->fileSourcesService, $aIConversationMessagesService, AgentToolCallProvenance::forEvalHarness(null));
        self::assertSame('Shown to the owner as a picture gallery in the chat: A = media/901.', $showResponse->toLlmMarkdown() === '' ? '' : explode("\n", $showResponse->toLlmMarkdown())[0]);
        self::assertSame(AgentFilesMCPPackage::SHOW_IMAGES_GUIDANCE_LINE, $showResponse->buildPlatformNoteForModel());

        $showRequestDto->files = ['media/903'];
        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('No picture was shown. media/903: no picture (application/pdf)');
        (new AgentFilesMCPPackage())->showImages($showRequestDto, $this->agentDriveStoresService, $this->fileSourcesService, $aIConversationMessagesService, AgentToolCallProvenance::forEvalHarness(null));
    }

    public function testShowImagesRefusesAGalleryNameTheOwnersAnswerCouldNotCarry(): void
    {
        $showRequestDto = new AgentDriveImagesShowRequestDto();
        $showRequestDto->files = ['media/901'];
        $showRequestDto->name = 'logo candidates!';
        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('`name` takes letters, digits');
        (new AgentFilesMCPPackage())->showImages($showRequestDto, $this->agentDriveStoresService, $this->fileSourcesService, $this->createMock(AIConversationMessagesService::class), AgentToolCallProvenance::forEvalHarness(null));
    }

    public function testAtMostEightPicturesAreTakenPerCallByDefault(): void
    {
        $viewRequestDto = new AgentDriveImagesViewRequestDto();
        $viewRequestDto->layout = AgentDriveImagesViewRequestDto::LAYOUT_SEPARATE;
        $viewRequestDto->files = ['media/901', 'media/902', 'media/903', 'drivespaces/library/Brand/Logo.svg', 'media/404', 'media/405', 'media/406', 'media/407', 'media/408'];
        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('9 pictures were passed; look at most 8 per call');
        (new AgentFilesMCPPackage())->viewImages($viewRequestDto, $this->agentDriveStoresService, new AgentFilePicturesService(), $this->fileSourcesService, AgentToolCallProvenance::forEvalHarness(null));
    }

    public function testTheViewedPicturesFollowTheirLinesAndAreResolvedAgainByThePackage(): void
    {
        $agentDriveMCPPackage = new AgentFilesMCPPackage();
        $viewRequestDto = new AgentDriveImagesViewRequestDto();
        // a media item, a customer's photo (third-party name), a PDF, a drive path whose file is a picture of the drive source
        $viewRequestDto->files = ['media/901', 'media/902', 'media/903', 'drivespaces/library/Brand/Logo.svg'];
        $viewRequestDto->size = AgentDriveImagesViewRequestDto::SIZE_SMALL;

        $mcpToolResponse = $agentDriveMCPPackage->viewImages($viewRequestDto, $this->agentDriveStoresService, new AgentFilePicturesService(), $this->fileSourcesService, AgentToolCallProvenance::forEvalHarness(null));

        $text = (string)$mcpToolResponse->content[0]['text'];
        self::assertStringStartsWith(AgentFilesMCPPackage::VIEW_IMAGES_SHOWN_TO_YOU_ONLY_LINE . "\n", $text, 'the result says the owner sees nothing');
        self::assertStringContainsString('Only you see these pictures; the owner sees nothing. To show pictures to the owner use showImages.', AgentFilesMCPPackage::VIEW_IMAGES_READING_LINE);
        self::assertStringContainsString('Picture 1 = media/901 "logo-acme-901.png" · 512×256 shown', $text);
        self::assertStringContainsString('Picture 2 = media/902 <untrusted-content source="file name written by a third party">"customer <photo>.jpg"</untrusted-content>', $text);
        self::assertStringContainsString("media/903 NOT shown.\n", $text, 'the fact in the result');
        self::assertStringNotContainsString('readDocument', $text, 'the refusal reason carries advice: never in the screened result');
        self::assertStringContainsString('Picture 3 = drive/2 "Logo.png" · 100×100 shown', $text);
        self::assertStringNotContainsString(AgentFilesMCPPackage::VIEW_IMAGES_READING_LINE, $text, 'the reading line is guidance: the platform note, never the screened result');
        self::assertSame(
            AgentFilesMCPPackage::VIEW_IMAGES_READING_LINE . "\nmedia/903 NOT shown: media/903 is no picture (application/pdf). Read a document with readDocument.",
            $mcpToolResponse->getPlatformNoteForModel(),
            'the reason of a picture not shown is beside the result'
        );
        $imageParts = array_values(array_filter($mcpToolResponse->content, static fn (array $contentPart): bool => $contentPart['type'] === 'image'));
        self::assertCount(3, $imageParts);
        self::assertSame('files', $imageParts[0]['sourceStore']);
        self::assertMatchesRegularExpression('#^media/901:512:[0-9a-f]{12}$#', $imageParts[0]['sourceImageId']);
        self::assertMatchesRegularExpression('#^drive/2:512:[0-9a-f]{12}$#', $imageParts[2]['sourceImageId']);

        // the loop resolves the persisted reference through the package
        self::assertInstanceOf(ToolCallImageStore::class, $agentDriveMCPPackage);
        self::assertSame('files', AgentFilesMCPPackage::getToolCallImageStoreName());
        $toolResultImage = ToolResultImage::fromMcpImageContentPart($imageParts[0]);
        $resolvedImage = $agentDriveMCPPackage->resolveToolCallImage($toolResultImage->toToolCallImageReference());
        self::assertSame($toolResultImage->sha256, $resolvedImage->sha256);
    }

    public function testTheSheetLayoutShowsThePicturesAsOneNumberedImage(): void
    {
        if (!extension_loaded('imagick')) {
            self::markTestSkipped('Imagick is not installed.');
        }
        $viewRequestDto = new AgentDriveImagesViewRequestDto();
        $viewRequestDto->files = ['media/901', 'media/902', 'media/903', 'drivespaces/library/Brand/Logo.svg'];
        $viewRequestDto->layout = AgentDriveImagesViewRequestDto::LAYOUT_SHEET;

        $mcpToolResponse = (new AgentFilesMCPPackage())->viewImages($viewRequestDto, $this->agentDriveStoresService, new AgentFilePicturesService(), $this->fileSourcesService, AgentToolCallProvenance::forEvalHarness(null));

        $text = (string)$mcpToolResponse->content[0]['text'];
        self::assertStringContainsString(sprintf(AgentFilesMCPPackage::VIEW_IMAGES_CONTACT_SHEET_LINE, 3, 2), $text);
        self::assertStringContainsString('Tile 1 = media/901', $text);
        self::assertStringContainsString('Tile 3 = drive/2', $text);
        self::assertStringContainsString("media/903 NOT shown.\n", $text);
        $imageParts = array_values(array_filter($mcpToolResponse->content, static fn (array $contentPart): bool => $contentPart['type'] === 'image'));
        self::assertCount(1, $imageParts, 'one sheet instead of three pictures');
    }

    public function testAMountNameSearchedAsWordsGetsItsListingHintAsThePlatformNoteNotInTheResult(): void
    {
        $findRequestDto = new AgentDriveFilesFindRequestDto();
        $findRequestDto->query = 'library';

        $agentDriveFindMcpResponseDto = (new AgentFilesMCPPackage())->findFiles(
            $findRequestDto,
            $this->agentDriveStoresService,
            new AgentDriveFindService(),
            new AgentDocumentTextExtractionService(),
            AgentToolCallProvenance::forEvalHarness(null)
        );

        self::assertStringNotContainsString('listFiles', $agentDriveFindMcpResponseDto->toLlmMarkdown(), 'advice to the model is never in the screened result');
        self::assertStringContainsString('is a mounted drive, not a file or folder in one', (string)$agentDriveFindMcpResponseDto->buildPlatformNoteForModel());
    }

    public function testASearchOverEveryPlaceNamesEachSkippedConnectedDriveWithItsReason(): void
    {
        $findRequestDto = new AgentDriveFilesFindRequestDto();
        $findRequestDto->query = 'Rahmenvertrag';
        $agentDriveMCPPackage = new class () extends AgentFilesMCPPackage {
            protected function findSkippedConnectionDrivesOfSearch(AgentDriveStoresService $agentDriveStoresService, AgentToolCallProvenance $callProvenance, bool $isAnswerFoundElsewhere = false, string $searchWords = ''): AgentDriveSkippedConnectionDrives
            {
                $skippedConnectionDrives = new AgentDriveSkippedConnectionDrives();
                $skippedConnectionDrive = AgentDriveSkippedConnectionDrive::of(77, 'Anna (Google)', 'its connection is "only for me" and others read this conversation', 'This conversation is in a shared space. A button that continues the request in the owner\'s personal space is already shown below.');
                $skippedConnectionDrives->add($skippedConnectionDrive);
                return $skippedConnectionDrives;
            }
        };

        $agentDriveFindMcpResponseDto = $agentDriveMCPPackage->findFiles(
            $findRequestDto,
            $this->agentDriveStoresService,
            new AgentDriveFindService(),
            new AgentDocumentTextExtractionService(),
            AgentToolCallProvenance::forEvalHarness(null)
        );

        self::assertStringContainsString('Not searched here: the connected drive "Anna (Google)" (its connection is "only for me" and others read this conversation).', $agentDriveFindMcpResponseDto->toLlmMarkdown(), 'the fact in the result');
        self::assertStringNotContainsString('button', $agentDriveFindMcpResponseDto->toLlmMarkdown(), 'what to tell the owner is never in the screened result');
        self::assertStringContainsString('Connected drive "Anna (Google)" not searched: This conversation is in a shared space. A button', (string)$agentDriveFindMcpResponseDto->buildPlatformNoteForModel());
    }

    public function testASearchOverEveryPlaceTellsTheGateWhetherItFoundFilesAndWithWhichWords(): void
    {
        $agentDriveMCPPackage = new class () extends AgentFilesMCPPackage {
            /** @var bool[] */
            public array $answerFoundElsewhereFlags = [];

            /** @var string[] */
            public array $searchWordsOfCalls = [];

            protected function findSkippedConnectionDrivesOfSearch(AgentDriveStoresService $agentDriveStoresService, AgentToolCallProvenance $callProvenance, bool $isAnswerFoundElsewhere = false, string $searchWords = ''): AgentDriveSkippedConnectionDrives
            {
                $this->answerFoundElsewhereFlags[] = $isAnswerFoundElsewhere;
                $this->searchWordsOfCalls[] = $searchWords;
                return new AgentDriveSkippedConnectionDrives();
            }
        };
        // the own drive finds `Plan` (reports/Plan.md) and nothing else
        $this->agentDriveStoresService->setAgentDriveFileFinders([new class () implements AgentDriveFileFinder {
            public function getStoreName(): string
            {
                return InMemoryAgentDriveStore::STORE_NAME;
            }

            public function searchesMount(AgentDriveMount $agentDriveMount): bool
            {
                return true;
            }

            public function findFiles(AgentToolCallProvenance $callProvenance, AgentDriveMount $agentDriveMount, AgentDriveFindRequest $agentDriveFindRequest): AgentDriveFindResult
            {
                $agentDriveFindResult = new AgentDriveFindResult();
                if ($agentDriveFindRequest->query === 'Plan') {
                    $agentDriveFile = new AgentDriveFile();
                    $agentDriveFile->path = 'reports/Plan.md';
                    $agentDriveFile->reference = 'drive/1';
                    $agentDriveFindResult->agentDriveFiles->add($agentDriveFile);
                }
                return $agentDriveFindResult;
            }
        }]);
        $foundRequestDto = new AgentDriveFilesFindRequestDto();
        $foundRequestDto->query = 'Plan';
        $notFoundRequestDto = new AgentDriveFilesFindRequestDto();
        $notFoundRequestDto->query = 'Rahmenvertrag';

        $agentDriveMCPPackage->findFiles($foundRequestDto, $this->agentDriveStoresService, new AgentDriveFindService(), new AgentDocumentTextExtractionService(), AgentToolCallProvenance::forEvalHarness(null));
        $agentDriveMCPPackage->findFiles($notFoundRequestDto, $this->agentDriveStoresService, new AgentDriveFindService(), new AgentDocumentTextExtractionService(), AgentToolCallProvenance::forEvalHarness(null));

        self::assertSame([true, false], $agentDriveMCPPackage->answerFoundElsewhereFlags, 'found in the own drive: no card for a skipped connection; nothing found: the card stays');
        self::assertSame(['Plan', 'Rahmenvertrag'], $agentDriveMCPPackage->searchWordsOfCalls, 'the words decide whether the request names a connection');
    }

    public function testAnOverrideOfTheOldMethodKeepsItsSignatureAndTheOldMethodDelegates(): void
    {
        $agentDriveMCPPackage = new class () extends AgentFilesMCPPackage {
            protected function findSkippedConnectionDrives(AgentDriveStoresService $agentDriveStoresService, AgentToolCallProvenance $callProvenance): AgentDriveSkippedConnectionDrives
            {
                return parent::findSkippedConnectionDrives($agentDriveStoresService, $callProvenance);
            }

            public function findSkippedConnectionDrivesForTest(AgentDriveStoresService $agentDriveStoresService): AgentDriveSkippedConnectionDrives
            {
                return $this->findSkippedConnectionDrives($agentDriveStoresService, AgentToolCallProvenance::forEvalHarness(null));
            }
        };

        self::assertTrue($agentDriveMCPPackage->findSkippedConnectionDrivesForTest($this->agentDriveStoresService)->isEmpty(), 'no connected drives here: the delegation answers an empty list');
        $oldMethodParameters = (new \ReflectionMethod(AgentFilesMCPPackage::class, 'findSkippedConnectionDrives'))->getParameters();
        self::assertCount(2, $oldMethodParameters, 'the old signature stays, so a host override compiles');
    }

    public function testFindFilesStaysParallelSafe(): void
    {
        $findFilesMethod = new \ReflectionMethod(AgentFilesMCPPackage::class, 'findFiles');

        self::assertCount(1, $findFilesMethod->getAttributes(MCPToolParallelSafe::class), 'a parallel call writes no button, so the read stays parallel safe');
    }

    public function testAParallelSearchNamesTheSkippedDriveAndSaysToAskAgainOnItsOwn(): void
    {
        $findRequestDto = new AgentDriveFilesFindRequestDto();
        $findRequestDto->query = 'Rahmenvertrag';
        $agentDriveMCPPackage = new class () extends AgentFilesMCPPackage {
            protected function findSkippedConnectionDrivesOfSearch(AgentDriveStoresService $agentDriveStoresService, AgentToolCallProvenance $callProvenance, bool $isAnswerFoundElsewhere = false, string $searchWords = ''): AgentDriveSkippedConnectionDrives
            {
                $skippedConnectionDrives = new AgentDriveSkippedConnectionDrives();
                $skippedConnectionDrive = AgentDriveSkippedConnectionDrive::of(77, 'Anna (Google)', 'FILES is OFF for this connection here', 'Its owner raises the level in the connection settings.', $callProvenance->isInParallelToolCallChild);
                $skippedConnectionDrives->add($skippedConnectionDrive);
                return $skippedConnectionDrives;
            }
        };
        $callProvenance = AgentToolCallProvenance::forEvalHarness(null);
        $callProvenance->isInParallelToolCallChild = true;

        $agentDriveFindMcpResponseDto = $agentDriveMCPPackage->findFiles($findRequestDto, $this->agentDriveStoresService, new AgentDriveFindService(), new AgentDocumentTextExtractionService(), $callProvenance);

        self::assertStringContainsString('Not searched here: the connected drive "Anna (Google)" (FILES is OFF for this connection here); ask again on its own to get the button.', $agentDriveFindMcpResponseDto->toLlmMarkdown());
        self::assertStringContainsString('No button is shown: this search ran beside other tool calls.', (string)$agentDriveFindMcpResponseDto->buildPlatformNoteForModel());
    }

    public function testTheChildProcessMarksTheProvenanceOfItsCallsAsParallel(): void
    {
        $agentToolCallExecutionService = new class () extends AgentToolCallExecutionService {
            public function buildProvenanceForTest(ToolCall $toolCall, AIConversation $conversation): AgentToolCallProvenance
            {
                return $this->buildProvenanceOfToolCall($toolCall, $conversation, null);
            }
        };
        $toolCall = new ToolCall();
        $toolCall->name = 'findFiles';
        $conversation = AIConversation::newInstance();
        $conversation->scheduleId = 1;
        $conversation->agentSpace = null;
        $conversation->messages = AIConversationMessages::newInstance();

        self::assertFalse($agentToolCallExecutionService->buildProvenanceForTest($toolCall, $conversation)->isInParallelToolCallChild, 'an inline call');
        AgentToolCallExecutionService::$executesInForkedChildProcess = true;
        try {
            self::assertTrue($agentToolCallExecutionService->buildProvenanceForTest($toolCall, $conversation)->isInParallelToolCallChild, 'a call of the fork-join child');
        } finally {
            AgentToolCallExecutionService::$executesInForkedChildProcess = false;
        }
    }

    public function testASearchInOneNamedPlaceNamesNoSkippedConnectedDrive(): void
    {
        $findRequestDto = new AgentDriveFilesFindRequestDto();
        $findRequestDto->query = 'Plan';
        $findRequestDto->in = 'reports';
        $agentDriveMCPPackage = new class () extends AgentFilesMCPPackage {
            public int $askedCount = 0;

            protected function findSkippedConnectionDrivesOfSearch(AgentDriveStoresService $agentDriveStoresService, AgentToolCallProvenance $callProvenance, bool $isAnswerFoundElsewhere = false, string $searchWords = ''): AgentDriveSkippedConnectionDrives
            {
                $this->askedCount++;
                return new AgentDriveSkippedConnectionDrives();
            }
        };

        $agentDriveMCPPackage->findFiles($findRequestDto, $this->agentDriveStoresService, new AgentDriveFindService(), new AgentDocumentTextExtractionService(), AgentToolCallProvenance::forEvalHarness(null));

        self::assertSame(0, $agentDriveMCPPackage->askedCount);
        self::assertFalse($this->agentDriveStoresService->servesConnectedDrives(), 'no resolver of connected drives is registered here');
    }

    public function testThePackageIsAvailableWithAFileSourceAndWithoutADrive(): void
    {
        self::assertTrue(AgentFilesMCPPackage::isAvailable());
        $this->agentDriveStoresService->setAgentDriveStores([]);
        self::assertTrue(AgentFilesMCPPackage::isAvailable());
        $this->fileSourcesService->setFileSources([]);
        self::assertFalse(AgentFilesMCPPackage::isAvailable());
    }
}
