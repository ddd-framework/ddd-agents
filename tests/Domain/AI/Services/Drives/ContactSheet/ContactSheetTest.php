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
        $imagick->setImageFormat('png');
        $pictureBytes = $imagick->getImageBlob();
        $imagick->clear();
        return base64_encode($pictureBytes);
    }
}
