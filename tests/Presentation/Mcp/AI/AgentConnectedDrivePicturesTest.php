<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\AI;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultImage;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallImageStoreService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallScopeService;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Domain\AI\Services\Drives\AgentFilePicturesService;
use DDD\Domain\AI\Services\Drives\FileSourcesAgentDriveStoreService;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Common\Entities\Files\Sources\FileAudience;
use DDD\Domain\Common\Entities\Files\Sources\FileFlowDecision;
use DDD\Domain\Common\Entities\Files\Sources\FileFlowTarget;
use DDD\Domain\Common\Services\Files\FileFlowPolicyService;
use DDD\Domain\Common\Services\Files\FileSourcesService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveFilesListRequestDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveImagesViewRequestDto;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\TieredAgentToolCallImageStoreServiceDouble;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\ToolPictureFixtures;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\ContentReadingInMemoryAgentDriveStore;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\ScriptedFileFlowPolicyService;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * viewImages with files of a drive store that is no file source (a connected drive's `external/<id>`): the picture is
 * read through the store's content reader (the reader of readDocument) within the byte cap, measured from its bytes,
 * asked to the flow rule with the target MODEL and rendered; a refusal of the store or the rule, an edit file of a
 * photo app and a picture over the pixel cap are not shown; a picture over the byte cap is refused from the size the
 * listing names before the reader downloads it, and again on the bytes. The picture stays out of the tiers and is read again
 * through the store only inside a tool call.
 */
class AgentConnectedDrivePicturesTest extends IntegrationTestCase
{
    protected ContentReadingInMemoryAgentDriveStore $connectedDriveStore;

    protected AgentDriveStoresService $agentDriveStoresService;

    protected FileSourcesService $fileSourcesService;

    protected ScriptedFileFlowPolicyService $flowPolicy;

    protected TieredAgentToolCallImageStoreServiceDouble $pictureStore;

    protected function setUp(): void
    {
        parent::setUp();
        if (Config::getSetting('Base.LazyLoad.defaultRepoType') === null) {
            LazyLoadRepo::setDafaultRepoType(LazyLoadRepo::DB);
        }
        $this->fileSourcesService = new FileSourcesService();
        $this->fileSourcesService->setFileSources([]);
        $this->replaceService(FileSourcesService::class, $this->fileSourcesService);
        $this->flowPolicy = new ScriptedFileFlowPolicyService();
        $this->replaceService(FileFlowPolicyService::class, $this->flowPolicy);
        $this->pictureStore = TieredAgentToolCallImageStoreServiceDouble::withTiers(true, true, null);
        $this->replaceService(AgentToolCallImageStoreService::class, $this->pictureStore);
        $this->connectedDriveStore = new ContentReadingInMemoryAgentDriveStore();
        $this->connectedDriveStore->referencesByPath = [
            'team-event/IMG_0001.jpg' => 'external/77',
            'team-event/IMG_0001.xmp' => 'external/78',
            'team-event/IMG_0002.jpg' => 'external/79',
            'team-event/IMG_0003.jpg' => 'external/80',
        ];
        $this->connectedDriveStore->bytesByPath = [
            'team-event/IMG_0001.jpg' => (string)base64_decode(ToolPictureFixtures::buildJpegBase64(800, 600)),
            'team-event/IMG_0001.xmp' => '<x:xmpmeta xmlns:x="adobe:ns:meta/"></x:xmpmeta>',
            // a PNG whose header names 9000 × 6000 pixels: refused from the header, never decoded
            'team-event/IMG_0003.jpg' => substr_replace((string)base64_decode(ToolPictureFixtures::buildPngBase64(10, 10)), pack('NN', 9000, 6000), 16, 8),
        ];
        $this->connectedDriveStore->forbiddenPaths = ['team-event/IMG_0002.jpg'];
        $this->agentDriveStoresService = new AgentDriveStoresService();
        $this->agentDriveStoresService->setAgentDriveStores([$this->connectedDriveStore, new FileSourcesAgentDriveStoreService()]);
        $this->replaceService(AgentDriveStoresService::class, $this->agentDriveStoresService);
        $this->replaceService(AgentToolCallScopeService::class, new AgentToolCallScopeService());
    }

    public function testAPictureOfAConnectedDriveIsReadThroughTheContentReaderAndShown(): void
    {
        $viewRequestDto = new AgentDriveImagesViewRequestDto();
        $viewRequestDto->files = ['team-event/IMG_0001.jpg'];
        $viewRequestDto->size = AgentDriveImagesViewRequestDto::SIZE_SMALL;

        $mcpToolResponse = (new AgentFilesMCPPackage())->viewImages($viewRequestDto, $this->agentDriveStoresService, new AgentFilePicturesService(), $this->fileSourcesService, AgentToolCallProvenance::forEvalHarness(null));

        $text = (string)$mcpToolResponse->content[0]['text'];
        self::assertStringContainsString('Picture 1 = external/77 <untrusted-content source="file name written by a third party">"IMG_0001.jpg"</untrusted-content> · 512×384 shown', $text);
        self::assertSame(['team-event/IMG_0001.jpg'], $this->connectedDriveStore->readPaths, 'read through the store, the reader readDocument uses');
        self::assertSame([(new AgentFilePicturesService())->getSettings()->maxViewedImageSourceBytes], $this->connectedDriveStore->readMaxBytes, 'within the byte cap of viewImages');
        self::assertSame([FileFlowTarget::KIND_MODEL], $this->flowPolicy->askedTargetKinds, 'the flow rule decides with the target MODEL');
        $imageParts = array_values(array_filter($mcpToolResponse->content, static fn (array $contentPart): bool => $contentPart['type'] === 'image'));
        self::assertCount(1, $imageParts);
        self::assertSame('image/jpeg', $imageParts[0]['mimeType']);
        self::assertSame(AgentFilePicturesService::STORE_NAME, $imageParts[0]['sourceStore']);
        self::assertMatchesRegularExpression('#^external/77:512:[0-9a-f]{12}$#', $imageParts[0]['sourceImageId']);
    }

    public function testThePictureIsReadAgainOnlyInsideAToolCall(): void
    {
        $agentFilesMCPPackage = new AgentFilesMCPPackage();
        $viewRequestDto = new AgentDriveImagesViewRequestDto();
        $viewRequestDto->files = ['external/77'];
        $viewRequestDto->size = AgentDriveImagesViewRequestDto::SIZE_SMALL;
        $callProvenance = AgentToolCallProvenance::forEvalHarness(null);
        $this->connectedDriveStore->referencesByPath['external/77'] = 'external/77';
        $this->connectedDriveStore->bytesByPath['external/77'] = $this->connectedDriveStore->bytesByPath['team-event/IMG_0001.jpg'];

        $mcpToolResponse = $agentFilesMCPPackage->viewImages($viewRequestDto, $this->agentDriveStoresService, new AgentFilePicturesService(), $this->fileSourcesService, $callProvenance);
        $imageParts = array_values(array_filter($mcpToolResponse->content, static fn (array $contentPart): bool => $contentPart['type'] === 'image'));
        $toolCallImageReference = ToolResultImage::fromMcpImageContentPart($imageParts[0])->toToolCallImageReference();

        self::assertNull($agentFilesMCPPackage->resolveToolCallImage($toolCallImageReference), 'outside a tool call no reach to check: the picture leaves the context');
        /** @var AgentToolCallScopeService $agentToolCallScopeService */
        $agentToolCallScopeService = DDDService::instance()->getService(AgentToolCallScopeService::class);
        $outerToolCallProvenance = $agentToolCallScopeService->enterToolCall($callProvenance);
        try {
            $resolvedImage = $agentFilesMCPPackage->resolveToolCallImage($toolCallImageReference);
        } finally {
            $agentToolCallScopeService->leaveToolCall($outerToolCallProvenance);
        }
        self::assertNotNull($resolvedImage, 'inside a tool call it is read again through the store');
        self::assertSame(ToolResultImage::fromMcpImageContentPart($imageParts[0])->sha256, $resolvedImage->sha256);
        self::assertCount(2, $this->connectedDriveStore->readPaths, 'never served from the tiers without the store\'s checks');
    }

    public function testRefusalsOfTheStoreTheRuleAndTheLimitsAreNotShown(): void
    {
        $viewRequestDto = new AgentDriveImagesViewRequestDto();
        $viewRequestDto->files = ['team-event/IMG_0001.xmp', 'team-event/IMG_0002.jpg', 'team-event/IMG_0003.jpg'];

        try {
            (new AgentFilesMCPPackage())->viewImages($viewRequestDto, $this->agentDriveStoresService, new AgentFilePicturesService(), $this->fileSourcesService, AgentToolCallProvenance::forEvalHarness(null));
            self::fail('no picture can be shown');
        } catch (BadRequestException $badRequestException) {
            self::assertStringContainsString('team-event/IMG_0001.xmp NOT shown: external/78 is an edit file of a photo app (xmp), no picture.', $badRequestException->getMessage());
            self::assertStringContainsString('team-event/IMG_0002.jpg NOT shown: team-event/IMG_0002.jpg waits for its virus scan', $badRequestException->getMessage());
            self::assertStringContainsString('team-event/IMG_0003.jpg NOT shown: external/80 is too large to look at (9000 × 6000 pixels, at most 50 megapixels).', $badRequestException->getMessage());
        }
    }

    public function testTheFlowRuleKeepsAPictureFromTheModel(): void
    {
        $this->flowPolicy->fileFlowDecision = FileFlowDecision::refuse('Pictures of connected drives are not shown to the agent here.');
        $viewRequestDto = new AgentDriveImagesViewRequestDto();
        $viewRequestDto->files = ['team-event/IMG_0001.jpg'];

        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('team-event/IMG_0001.jpg NOT shown: Pictures of connected drives are not shown to the agent here.');
        (new AgentFilesMCPPackage())->viewImages($viewRequestDto, $this->agentDriveStoresService, new AgentFilePicturesService(), $this->fileSourcesService, AgentToolCallProvenance::forEvalHarness(null));
    }

    public function testAFileOfAConnectedDriveIsAPersonalFileForTheFlowRule(): void
    {
        $agentFilePicturesService = new AgentFilePicturesService();
        $agentDrivePath = $this->agentDriveStoresService->resolveDrivePath($this->agentDriveStoresService->findMountsOfCall(AgentToolCallProvenance::forEvalHarness(null)), 'team-event/IMG_0001.jpg');
        $agentDriveFile = $this->connectedDriveStore->findDriveFiles(AgentToolCallProvenance::forEvalHarness(null), [$agentDrivePath])->first();

        $fileContent = $agentFilePicturesService->readDriveFilePictureContent(AgentToolCallProvenance::forEvalHarness(null), $agentDrivePath, $agentDriveFile);

        self::assertSame(FileAudience::PERSONAL, $fileContent->fileFacts->audience);
        self::assertSame('image/jpeg', $fileContent->fileFacts->contentType, 'measured from the bytes');
        self::assertSame(800, $fileContent->fileFacts->width);
        self::assertTrue($fileContent->fileFacts->isContentUntrusted);
    }

    public function testAPictureOverTheByteCapIsRefusedFromTheListedSizeBeforeTheReaderIsCalled(): void
    {
        $agentFilePicturesService = new AgentFilePicturesService();
        $maxBytes = $agentFilePicturesService->getSettings()->maxViewedImageSourceBytes;
        $agentDrivePath = $this->agentDriveStoresService->resolveDrivePath($this->agentDriveStoresService->findMountsOfCall(AgentToolCallProvenance::forEvalHarness(null)), 'team-event/IMG_0001.jpg');
        $agentDriveFile = $this->connectedDriveStore->findDriveFiles(AgentToolCallProvenance::forEvalHarness(null), [$agentDrivePath])->first();
        $agentDriveFile->sizeBytes = $maxBytes + 1;

        try {
            $agentFilePicturesService->readDriveFilePictureContent(AgentToolCallProvenance::forEvalHarness(null), $agentDrivePath, $agentDriveFile);
            self::fail('a picture over the byte cap is refused');
        } catch (BadRequestException $badRequestException) {
            self::assertSame(AgentFilePicturesService::buildPictureSourceTooLargeText('external/77', $maxBytes + 1, $maxBytes), $badRequestException->getMessage());
        }
        self::assertSame([], $this->connectedDriveStore->readPaths, 'the store\'s reader never downloads it');
    }

    public function testAReaderThatHandsOverMoreThanTheCapIsRefusedAfterTheReadWithTheSameText(): void
    {
        $agentFilePicturesService = new AgentFilePicturesService();
        $maxBytes = $agentFilePicturesService->getSettings()->maxViewedImageSourceBytes;
        $this->connectedDriveStore->ignoresMaxBytes = true;
        $this->connectedDriveStore->bytesByPath['team-event/IMG_0001.jpg'] .= str_repeat("\0", $maxBytes);
        $agentDrivePath = $this->agentDriveStoresService->resolveDrivePath($this->agentDriveStoresService->findMountsOfCall(AgentToolCallProvenance::forEvalHarness(null)), 'team-event/IMG_0001.jpg');
        $agentDriveFile = $this->connectedDriveStore->findDriveFiles(AgentToolCallProvenance::forEvalHarness(null), [$agentDrivePath])->first();
        $agentDriveFile->sizeBytes = null;

        try {
            $agentFilePicturesService->readDriveFilePictureContent(AgentToolCallProvenance::forEvalHarness(null), $agentDrivePath, $agentDriveFile);
            self::fail('bytes over the cap are refused after the read');
        } catch (BadRequestException $badRequestException) {
            $readSizeBytes = strlen($this->connectedDriveStore->bytesByPath['team-event/IMG_0001.jpg']);
            self::assertSame(AgentFilePicturesService::buildPictureSourceTooLargeText('external/77', $readSizeBytes, $maxBytes), $badRequestException->getMessage());
        }
        self::assertSame(['team-event/IMG_0001.jpg'], $this->connectedDriveStore->readPaths);
    }

    public function testListFilesSaysHowManyPicturesAFolderOfEditFilesHolds(): void
    {
        $listRequestDto = new AgentDriveFilesListRequestDto();
        $listRequestDto->path = 'team-event';

        $agentDriveFilesMcpResponseDto = (new AgentFilesMCPPackage())->listFiles($listRequestDto, $this->agentDriveStoresService, AgentToolCallProvenance::forEvalHarness(null));

        self::assertSame('Only 3 picture(s) here; 1 further file(s) .xmp are edit files of photo apps, not photos.', $agentDriveFilesMcpResponseDto->note);
    }
}
