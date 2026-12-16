<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Drives\ContactSheet;

use DDD\Domain\AI\Entities\Drives\AgentFileSourceSettings;
use DDD\Domain\AI\Services\Drives\AgentContactSheetService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Untrusted\RasterImageDecoder;
use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveImagesViewRequestDto;
use Imagick;
use ImagickPixel;
use PHPUnit\Framework\TestCase;

/** Many pictures for the model's eyes as ONE numbered contact sheet within its size cap. */
class ContactSheetTest extends TestCase
{
    public function testThirtyPicturesBecomeOneSheetWithinTheCap(): void
    {
        if (!extension_loaded('imagick')) {
            self::markTestSkipped('Imagick is not installed.');
        }
        $picturesBase64 = [];
        for ($pictureNumber = 0; $pictureNumber < 30; $pictureNumber++) {
            $picturesBase64[] = $this->buildPictureBase64($pictureNumber % 2 === 0 ? 'red' : 'blue', 900, 600);
        }
        $picturesBase64[] = base64_encode('not a picture');

        $contactSheet = (new AgentContactSheetService())->composeContactSheet($picturesBase64);

        self::assertSame('image/jpeg', $contactSheet->mimeType);
        self::assertLessThanOrEqual(AgentContactSheetService::SHEET_MAX_EDGE_PIXELS, max($contactSheet->width, $contactSheet->height));
        self::assertSame(6 * AgentContactSheetService::findTileEdgePixels(6, 6), $contactSheet->width, '31 pictures: 6 columns');
        self::assertSame('jpeg', strtolower((string)RasterImageDecoder::detectFormat(base64_decode($contactSheet->base64Data))));
    }

    public function testNoDecodablePictureIsRefused(): void
    {
        if (!extension_loaded('imagick')) {
            self::markTestSkipped('Imagick is not installed.');
        }
        $this->expectException(BadRequestException::class);
        (new AgentContactSheetService())->composeContactSheet([base64_encode('<svg/>')]);
    }

    public function testAHostWithoutTextRenderingKeepsTheSheetAndLogsOncePerProcess(): void
    {
        if (!extension_loaded('imagick')) {
            self::markTestSkipped('Imagick is not installed.');
        }
        $textlessContactSheetService = new class extends AgentContactSheetService {
            /** @var string[] */
            public static array $logLines = [];

            public static function forgetLoggedTextRendering(): void
            {
                static::$isTextRenderingUnavailableLogged = false;
                static::$logLines = [];
            }

            protected function annotateTileNumber(Imagick $sheet, string $label, int $cellLeft, int $bandTop, int $tileEdgePixels): void
            {
                throw new \ImagickException("delegate library support not built-in (Freetype); not authorized `PS'");
            }

            protected function writeTextRenderingUnavailableLog(string $logMessage, string $reason): void
            {
                static::$logLines[] = $logMessage . ' ' . $reason;
            }
        };
        $textlessContactSheetService::forgetLoggedTextRendering();
        try {
            $picturesBase64 = [$this->buildPictureBase64('red', 60, 40), $this->buildPictureBase64('blue', 60, 40), $this->buildPictureBase64('red', 40, 60)];
            $firstSheet = $textlessContactSheetService->composeContactSheet($picturesBase64);
            $secondSheet = $textlessContactSheetService->composeContactSheet($picturesBase64);
            self::assertSame('image/jpeg', $firstSheet->mimeType);
            self::assertSame('image/jpeg', $secondSheet->mimeType);
            self::assertCount(1, $textlessContactSheetService::$logLines, 'one line per process, not per tile or sheet');
            self::assertStringContainsString('ImageMagick draws no text', $textlessContactSheetService::$logLines[0]);
            self::assertStringContainsString('Freetype', $textlessContactSheetService::$logLines[0]);
        } finally {
            $textlessContactSheetService::forgetLoggedTextRendering();
        }
    }

    public function testTheSheetIsTheDefaultAboveTheThreshold(): void
    {
        self::assertFalse(AgentFilesMCPPackage::showsViewedPicturesAsContactSheet(null, 6, 6));
        self::assertTrue(AgentFilesMCPPackage::showsViewedPicturesAsContactSheet(null, 7, 6));
        self::assertFalse(AgentFilesMCPPackage::showsViewedPicturesAsContactSheet(AgentDriveImagesViewRequestDto::LAYOUT_SEPARATE, 7, 6));
        self::assertTrue(AgentFilesMCPPackage::showsViewedPicturesAsContactSheet(AgentDriveImagesViewRequestDto::LAYOUT_SHEET, 2, 6));
        $agentFileSourceSettings = AgentFileSourceSettings::fromConfigNode([]);
        self::assertSame(AgentFileSourceSettings::DEFAULT_CONTACT_SHEET_ABOVE, $agentFileSourceSettings->contactSheetAbove);
        self::assertSame(AgentFileSourceSettings::DEFAULT_MAX_PER_CONTACT_SHEET, $agentFileSourceSettings->maxPerContactSheet);
    }

    protected function buildPictureBase64(string $colour, int $width, int $height): string
    {
        $imagick = new Imagick();
        $imagick->newImage($width, $height, new ImagickPixel($colour));
        RasterImageDecoder::setOutputFormat($imagick, RasterImageDecoder::FORMAT_PNG);
        $pictureBytes = $imagick->getImageBlob();
        $imagick->clear();
        return base64_encode($pictureBytes);
    }
}
