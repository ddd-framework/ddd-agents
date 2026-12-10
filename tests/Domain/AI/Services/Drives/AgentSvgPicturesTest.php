<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\MCPPackages\ToolCallImageReference;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallImageStoreService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallScopeService;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Domain\AI\Services\Drives\AgentFilePicturesService;
use DDD\Domain\AI\Services\Drives\FileSourcesAgentDriveStoreService;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Common\Entities\Files\Sources\FileAudience;
use DDD\Domain\Common\Entities\Files\Sources\FileReference;
use DDD\Domain\Common\Services\Files\FileFlowPolicyService;
use DDD\Domain\Common\Services\Files\FileSourcesService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Untrusted\RasterImageDecoder;
use DDD\Infrastructure\Untrusted\SvgRasterizer;
use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveImagesViewRequestDto;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\TieredAgentToolCallImageStoreServiceDouble;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\ToolPictureFixtures;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\ArrayFileSource;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\ContentReadingInMemoryAgentDriveStore;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\ScriptedFileFlowPolicyService;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\ScriptedSvgAgentFilePicturesService;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * viewImages and an SVG: Core's `SvgRasterizer` draws it as a PNG when it can run here (rsvg-convert under a memory
 * cap); otherwise the SVG is refused with "cannot rasterise SVG here: <reason>" instead of "no picture", before a byte
 * is read (by the type or the name) or after a measure by libmagic only (when the listing named neither). A malicious
 * SVG (external references, a script, entity expansion, a file include) is never fetched from: refused unread, or
 * handed only to Core's rasteriser, which sanitises it first. The tests with the real renderer skip themselves on a
 * machine without rsvg-convert and prlimit (macOS development machines); the scripted rasteriser covers the rest.
 */
class AgentSvgPicturesTest extends IntegrationTestCase
{
    /** @var string The reason the scripted rasteriser names when it is unavailable */
    public const string SCRIPTED_UNAVAILABILITY_REASON = 'no renderer on this test machine';

    protected ArrayFileSource $mediaSource;

    protected ContentReadingInMemoryAgentDriveStore $connectedDriveStore;

    protected AgentDriveStoresService $agentDriveStoresService;

    protected FileSourcesService $fileSourcesService;

    /** @var resource|null A listening socket the malicious SVG points at: a fetch would connect to it */
    protected $tripwireServer = null;

    protected string $tripwireUrl = '';

    protected function setUp(): void
    {
        parent::setUp();
        if (Config::getSetting('Base.LazyLoad.defaultRepoType') === null) {
            LazyLoadRepo::setDafaultRepoType(LazyLoadRepo::DB);
        }
        $tripwireServer = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
        self::assertNotFalse($tripwireServer, 'a local socket for the fetch tripwire: ' . $errorMessage);
        $this->tripwireServer = $tripwireServer;
        $this->tripwireUrl = 'http://' . stream_socket_get_name($tripwireServer, false) . '/';

        $this->mediaSource = new ArrayFileSource('media');
        $this->mediaSource->addFile('901', 'logo-acme.svg', 'image/svg+xml', $this->buildMaliciousSvg(), FileAudience::PUBLIC, true);
        // a source that names a raster type for SVG bytes: the bytes decide
        $this->mediaSource->addFile('902', 'logo-acme-902.png', 'image/png', $this->buildMaliciousSvg(), FileAudience::PUBLIC, true);
        $this->mediaSource->addFile('903', 'logo-acme-903.png', 'image/png', (string)base64_decode(ToolPictureFixtures::buildPngBase64(800, 400)), FileAudience::PUBLIC);
        $this->mediaSource->addFile('904', 'logo-clean.svg', 'image/svg+xml', $this->buildCleanSvg(), FileAudience::PUBLIC, true);
        // no DOCTYPE: the sanitiser keeps the document and strips every reference that would reach the tripwire
        $this->mediaSource->addFile('905', 'logo-references.svg', 'image/svg+xml', $this->buildSvgWithExternalReferences(), FileAudience::PUBLIC, true);
        $this->fileSourcesService = new FileSourcesService();
        $this->fileSourcesService->setFileSources([$this->mediaSource]);
        $this->replaceService(FileSourcesService::class, $this->fileSourcesService);
        $this->replaceService(FileFlowPolicyService::class, new ScriptedFileFlowPolicyService());
        $this->replaceService(AgentToolCallImageStoreService::class, TieredAgentToolCallImageStoreServiceDouble::withTiers(true, true, null));

        $this->connectedDriveStore = new ContentReadingInMemoryAgentDriveStore();
        $this->connectedDriveStore->referencesByPath = [
            'brand/Logo.svg' => 'external/77',
            // no type, no extension: only the bytes say it is an SVG
            'brand/logo-mark' => 'external/78',
        ];
        $this->connectedDriveStore->bytesByPath = [
            'brand/Logo.svg' => $this->buildMaliciousSvg(),
            'brand/logo-mark' => $this->buildMaliciousSvg(),
        ];
        $this->agentDriveStoresService = new AgentDriveStoresService();
        $this->agentDriveStoresService->setAgentDriveStores([$this->connectedDriveStore, new FileSourcesAgentDriveStoreService()]);
        $this->replaceService(AgentDriveStoresService::class, $this->agentDriveStoresService);
        $this->replaceService(AgentToolCallScopeService::class, new AgentToolCallScopeService());
    }

    protected function tearDown(): void
    {
        if (is_resource($this->tripwireServer)) {
            fclose($this->tripwireServer);
        }
        parent::tearDown();
    }

    public function testAnSvgOfAFileSourceIsRefusedByItsTypeBeforeAByteIsRead(): void
    {
        try {
            $this->buildUnavailableRasteriserService()->renderPictureForModel(new FileReference('media', '901'), 1024);
            self::fail('an SVG was shown');
        } catch (BadRequestException $refusal) {
            self::assertSame('media/901: cannot rasterise SVG here: ' . self::SCRIPTED_UNAVAILABILITY_REASON . '. Show it to the owner with showFiles.', $refusal->getMessage());
        }
        self::assertSame(0, $this->mediaSource->readCount, 'no byte of the SVG was read');
        $this->assertNothingWasFetched();
    }

    public function testAKeptSvgPictureIsNotReadAgainWhereNoRasteriserRuns(): void
    {
        $toolCallImageReference = new ToolCallImageReference();
        $toolCallImageReference->sourceStore = AgentFilePicturesService::STORE_NAME;
        $toolCallImageReference->sourceImageId = 'media/901:1024';

        self::assertNull($this->buildUnavailableRasteriserService()->resolvePicture($toolCallImageReference));
        self::assertSame(0, $this->mediaSource->readCount, 'no byte of the SVG was read');
        $this->assertNothingWasFetched();
    }

    public function testSvgBytesBehindARasterTypeAreRefusedByTheMeasuredTypeAndNeverDecoded(): void
    {
        try {
            $this->buildUnavailableRasteriserService()->renderPictureForModel(new FileReference('media', '902'), 1024);
            self::fail('SVG bytes were decoded');
        } catch (BadRequestException $refusal) {
            self::assertStringStartsWith('media/902: cannot rasterise SVG here: ', $refusal->getMessage());
            self::assertStringNotContainsString('can be rendered', $refusal->getMessage(), 'refused before the decoder saw it');
        }
        $this->assertNothingWasFetched();
    }

    public function testViewImagesShowsThePngAndSaysWhyTheSvgsAreNotShown(): void
    {
        $viewRequestDto = new AgentDriveImagesViewRequestDto();
        $viewRequestDto->files = ['media/901', 'brand/Logo.svg', 'brand/logo-mark', 'media/903'];

        $mcpToolResponse = (new AgentFilesMCPPackage())->viewImages($viewRequestDto, $this->agentDriveStoresService, $this->buildUnavailableRasteriserService(), $this->fileSourcesService, AgentToolCallProvenance::forEvalHarness(null));

        $text = (string)$mcpToolResponse->content[0]['text'];
        self::assertStringContainsString('media/901 NOT shown.', $text);
        self::assertStringContainsString('Picture 1 = media/903', $text);
        $platformNote = (string)$mcpToolResponse->getPlatformNoteForModel();
        self::assertStringContainsString('media/901 NOT shown: media/901: cannot rasterise SVG here: ' . self::SCRIPTED_UNAVAILABILITY_REASON . '.', $platformNote);
        self::assertStringContainsString('brand/Logo.svg NOT shown: external/77: cannot rasterise SVG here:', $platformNote);
        self::assertStringContainsString('brand/logo-mark NOT shown: external/78: cannot rasterise SVG here:', $platformNote);
        self::assertStringNotContainsString('no picture', $platformNote);
        self::assertSame(['brand/logo-mark'], $this->connectedDriveStore->readPaths, 'the SVG named by its name was not downloaded; the one without a name was read, measured and refused');
        $imageParts = array_values(array_filter($mcpToolResponse->content, static fn (array $contentPart): bool => $contentPart['type'] === 'image'));
        self::assertCount(1, $imageParts, 'only the PNG reaches the model');
        $this->assertNothingWasFetched();
    }

    public function testCoresReasonIsPassedThroughWhenTheRasteriserCannotRunHere(): void
    {
        $unavailabilityReason = SvgRasterizer::findUnavailabilityReason();
        if ($unavailabilityReason === null) {
            self::markTestSkipped('rsvg-convert and prlimit are installed here: the refusal with Core\'s reason is covered by the scripted rasteriser.');
        }
        try {
            (new AgentFilePicturesService())->renderPictureForModel(new FileReference('media', '904'), 1024);
            self::fail('an SVG was shown without a rasteriser');
        } catch (BadRequestException $refusal) {
            self::assertStringContainsString('media/904: cannot rasterise SVG here: ' . rtrim($unavailabilityReason, '. '), $refusal->getMessage());
        }
        self::assertSame(0, $this->mediaSource->readCount, 'no byte of the SVG was read');
    }

    public function testWithoutCoresRasteriserClassTheOldReasonIsNamed(): void
    {
        self::assertSame('no safe SVG rasteriser is available on this server', AgentFilePicturesService::SVG_RASTERISER_UNAVAILABLE_REASON);
        self::assertSame(
            'media/1: cannot rasterise SVG here: no safe SVG rasteriser is available on this server. Show it to the owner with showFiles.',
            AgentFilePicturesService::buildSvgNotRasterisedText('media/1')
        );
    }

    public function testViewImagesShowsAnSvgAsThePngTheRasteriserDrew(): void
    {
        $agentFilePicturesService = new ScriptedSvgAgentFilePicturesService();
        $agentFilePicturesService->scriptedPngBytes = (string)base64_decode(ToolPictureFixtures::buildPngBase64(300, 150));
        $viewRequestDto = new AgentDriveImagesViewRequestDto();
        $viewRequestDto->files = ['media/904', 'brand/Logo.svg'];
        $viewRequestDto->size = AgentDriveImagesViewRequestDto::SIZE_LARGE;

        $mcpToolResponse = (new AgentFilesMCPPackage())->viewImages($viewRequestDto, $this->agentDriveStoresService, $agentFilePicturesService, $this->fileSourcesService, AgentToolCallProvenance::forEvalHarness(null));

        $text = (string)$mcpToolResponse->content[0]['text'];
        self::assertStringContainsString('Picture 1 = media/904', $text);
        self::assertStringContainsString('Picture 2 = external/77', $text);
        $imageParts = array_values(array_filter($mcpToolResponse->content, static fn (array $contentPart): bool => $contentPart['type'] === 'image'));
        self::assertCount(2, $imageParts, 'both SVGs reach the model as pictures');
        foreach ($imageParts as $imagePart) {
            // the PNG the rasteriser drew, brought to the wire profile like every tool picture
            self::assertContains($imagePart['mimeType'], ['image/png', 'image/webp', 'image/jpeg']);
        }
        self::assertSame([1024, 1024], $agentFilePicturesService->rasterisedEdges, 'a large view of an SVG is drawn at svgMaxEdgePixels');
        self::assertSame($this->buildCleanSvg(), $agentFilePicturesService->rasterisedSvgBytes[0], 'the raw bytes go to Core\'s rasteriser, which sanitises them');
    }

    public function testAnSvgTheRasteriserRefusesIsNamedAsRefused(): void
    {
        $agentFilePicturesService = new ScriptedSvgAgentFilePicturesService();
        try {
            $agentFilePicturesService->renderPictureForModel(new FileReference('media', '901'), 512);
            self::fail('a refused SVG was shown');
        } catch (BadRequestException $refusal) {
            self::assertSame(
                'media/901: cannot rasterise SVG here: ' . AgentFilePicturesService::SVG_RASTERISATION_FAILED_REASON . '. Show it to the owner with showFiles.',
                $refusal->getMessage()
            );
        }
        self::assertSame([512], $agentFilePicturesService->rasterisedEdges, 'a small view is drawn at its own edge');
        $this->assertNothingWasFetched();
    }

    public function testCoreRasterisesAnSvgToAPngWithinTheEdge(): void
    {
        $this->skipUnlessCoreCanRasterise();
        $toolResultImage = (new AgentFilePicturesService())->renderPictureForModel(new FileReference('media', '904'), 2048);

        self::assertSame('image/png', $toolResultImage->mimeType);
        self::assertLessThanOrEqual(1024, max($toolResultImage->width, $toolResultImage->height), 'fitted into svgMaxEdgePixels');
        self::assertSame('image/png', RasterImageDecoder::probe((string)base64_decode($toolResultImage->base64Data))->mimeType);
        $this->assertNothingWasFetched();
    }

    public function testCoreNeverFetchesWhatAMaliciousSvgNames(): void
    {
        $this->skipUnlessCoreCanRasterise();
        try {
            (new AgentFilePicturesService())->renderPictureForModel(new FileReference('media', '905'), 512);
        } catch (BadRequestException) {
            // refused by the sanitiser is as good: what counts is that nothing was fetched
        }
        try {
            (new AgentFilePicturesService())->renderPictureForModel(new FileReference('media', '901'), 512);
            self::fail('an SVG with entities was drawn');
        } catch (BadRequestException $refusal) {
            self::assertStringContainsString(AgentFilePicturesService::SVG_RASTERISATION_FAILED_REASON, $refusal->getMessage());
        }
        $this->assertNothingWasFetched();
    }

    public function testOnlySvgSuffixesAndTheSvgTypeCountAsSvg(): void
    {
        self::assertTrue(AgentFilePicturesService::isSvgPicture('image/svg+xml; charset=utf-8', 'logo'));
        self::assertTrue(AgentFilePicturesService::isSvgPicture(null, 'Logo.SVG'));
        self::assertTrue(AgentFilePicturesService::isSvgPicture('application/gzip', 'logo.svgz'));
        self::assertFalse(AgentFilePicturesService::isSvgPicture('image/png', 'logo.png'));
        self::assertFalse(AgentFilePicturesService::isSvgPicture(null, 'svg-logo.png'));
    }

    protected function buildUnavailableRasteriserService(): ScriptedSvgAgentFilePicturesService
    {
        $agentFilePicturesService = new ScriptedSvgAgentFilePicturesService();
        $agentFilePicturesService->scriptedUnavailabilityReason = self::SCRIPTED_UNAVAILABILITY_REASON;
        return $agentFilePicturesService;
    }

    protected function skipUnlessCoreCanRasterise(): void
    {
        $unavailabilityReason = SvgRasterizer::findUnavailabilityReason();
        if ($unavailabilityReason !== null) {
            self::markTestSkipped('Core cannot rasterise SVG on this machine (' . $unavailabilityReason . '); runs where rsvg-convert (librsvg2-bin) and prlimit are installed.');
        }
    }

    protected function buildCleanSvg(): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" width="400" height="200" viewBox="0 0 400 200">'
            . '<rect width="400" height="200" fill="#1d4ed8"/><circle cx="200" cy="100" r="60" fill="#facc15"/></svg>';
    }

    /** An SVG without a DOCTYPE whose references point at the tripwire: an image, a sprite, a stylesheet, a script */
    protected function buildSvgWithExternalReferences(): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="200" height="100">'
            . '<style>@import url(' . $this->tripwireUrl . 'style.css); rect { fill: url(' . $this->tripwireUrl . 'paint.svg#p); }</style>'
            . '<script>fetch("' . $this->tripwireUrl . 'script")</script>'
            . '<image xlink:href="' . $this->tripwireUrl . 'image.png" width="10" height="10"/>'
            . '<use href="' . $this->tripwireUrl . 'sprite.svg#icon"/>'
            . '<rect width="200" height="100"/></svg>';
    }

    /** An SVG that fetches, includes a file, runs a script and expands entities, if anything ever parsed it */
    protected function buildMaliciousSvg(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<!DOCTYPE svg [' . "\n"
            . '  <!ENTITY lol "lollollollollollollollollollol">' . "\n"
            . '  <!ENTITY lol2 "&lol;&lol;&lol;&lol;&lol;&lol;&lol;&lol;&lol;&lol;">' . "\n"
            . '  <!ENTITY lol3 "&lol2;&lol2;&lol2;&lol2;&lol2;&lol2;&lol2;&lol2;&lol2;&lol2;">' . "\n"
            . '  <!ENTITY include SYSTEM "file:///etc/passwd">' . "\n"
            . '  <!ENTITY remote SYSTEM "' . $this->tripwireUrl . 'entity">' . "\n"
            . ']>' . "\n"
            . '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="200" height="100" onload="alert(1)">' . "\n"
            . '  <style>@import url(' . $this->tripwireUrl . 'style.css);</style>' . "\n"
            . '  <script>fetch("' . $this->tripwireUrl . 'script")</script>' . "\n"
            . '  <image xlink:href="' . $this->tripwireUrl . 'image.png" width="10" height="10"/>' . "\n"
            . '  <use href="' . $this->tripwireUrl . 'sprite.svg#icon"/>' . "\n"
            . '  <text x="0" y="20">&lol3;&include;&remote;</text>' . "\n"
            . '</svg>' . "\n";
    }

    protected function assertNothingWasFetched(): void
    {
        $connection = @stream_socket_accept($this->tripwireServer, 0.2);
        self::assertFalse($connection, 'nothing connected to the address the SVG names');
    }
}
