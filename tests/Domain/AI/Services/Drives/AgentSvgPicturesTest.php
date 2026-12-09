<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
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
use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveImagesViewRequestDto;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\TieredAgentToolCallImageStoreServiceDouble;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\ToolPictureFixtures;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\ArrayFileSource;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\ContentReadingInMemoryAgentDriveStore;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\ScriptedFileFlowPolicyService;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * viewImages and an SVG: no safe SVG rasteriser exists in the untrusted-input standard yet, so an SVG is refused with
 * "cannot rasterise SVG here: <reason>" instead of "no picture". The refusal comes from the type or the name before a
 * byte is read, or from the measured type (libmagic, no parser) when the listing named neither; a malicious SVG
 * (external references, a script, entity expansion, a file include) is never parsed, fetched from or decoded.
 */
class AgentSvgPicturesTest extends IntegrationTestCase
{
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
        if (Config::getEnv('LAZYLOAD_DEFAULT_REPO_TYPE') === null) {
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
            (new AgentFilePicturesService())->renderPictureForModel(new FileReference('media', '901'), 1024);
            self::fail('an SVG was shown');
        } catch (BadRequestException $refusal) {
            self::assertSame('media/901: cannot rasterise SVG here: no safe SVG rasteriser is available on this server. Show it to the owner with showFiles.', $refusal->getMessage());
        }
        self::assertSame(0, $this->mediaSource->readCount, 'no byte of the SVG was read');
        $this->assertNothingWasFetched();
    }

    public function testSvgBytesBehindARasterTypeAreRefusedByTheMeasuredTypeAndNeverDecoded(): void
    {
        try {
            (new AgentFilePicturesService())->renderPictureForModel(new FileReference('media', '902'), 1024);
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

        $mcpToolResponse = (new AgentFilesMCPPackage())->viewImages($viewRequestDto, $this->agentDriveStoresService, new AgentFilePicturesService(), $this->fileSourcesService, AgentToolCallProvenance::forEvalHarness(null));

        $text = (string)$mcpToolResponse->content[0]['text'];
        self::assertStringContainsString('media/901 NOT shown.', $text);
        self::assertStringContainsString('Picture 1 = media/903', $text);
        $platformNote = (string)$mcpToolResponse->getPlatformNoteForModel();
        self::assertStringContainsString('media/901 NOT shown: media/901: cannot rasterise SVG here: no safe SVG rasteriser is available on this server.', $platformNote);
        self::assertStringContainsString('brand/Logo.svg NOT shown: external/77: cannot rasterise SVG here:', $platformNote);
        self::assertStringContainsString('brand/logo-mark NOT shown: external/78: cannot rasterise SVG here:', $platformNote);
        self::assertStringNotContainsString('no picture', $platformNote);
        self::assertSame(['brand/logo-mark'], $this->connectedDriveStore->readPaths, 'the SVG named by its name was not downloaded; the one without a name was read, measured and refused');
        $imageParts = array_values(array_filter($mcpToolResponse->content, static fn (array $contentPart): bool => $contentPart['type'] === 'image'));
        self::assertCount(1, $imageParts, 'only the PNG reaches the model');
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
