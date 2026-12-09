<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\MCPPackages\ToolResultImage;
use DDD\Domain\AI\Services\Drives\AgentFilePicturesService;
use Imagick;
use ImagickDraw;
use ImagickPixel;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * A transparent picture is laid on a background the model can see it on: a light drawing (a white logo made for a dark
 * page header) on a dark one, a dark drawing on white; an opaque picture and other types pass unchanged.
 */
class TransparentPictureForModelTest extends TestCase
{
    protected TransparentPictureAgentFilePicturesService $service;

    protected function setUp(): void
    {
        if (!class_exists(Imagick::class)) {
            self::markTestSkipped('Imagick is not installed');
        }
    }

    public function testAWhiteDrawingOnTransparencyIsShownOnADarkBackground(): void
    {
        $this->service = $this->buildService();
        $composedBytes = $this->service->composeForTest($this->buildDrawing('white', 'transparent'), 'image/png');

        self::assertLessThan(0.2, $this->readLuminanceAt($composedBytes, 2, 2), 'the corner is the dark background');
        self::assertGreaterThan(0.8, $this->readLuminanceAt($composedBytes, 50, 20), 'the drawing stays white');
        $toolResultImage = ToolResultImage::fromMcpImageContentPart(['type' => 'image', 'data' => base64_encode($composedBytes), 'mimeType' => 'image/png', 'sourceStore' => 'files', 'sourceImageId' => 'media/1:512:test']);
        self::assertStringContainsString('shown on a dark background', (string)$this->service->describeShownBackground($toolResultImage));
    }

    public function testADarkDrawingOnTransparencyIsShownOnWhite(): void
    {
        $composedBytes = $this->buildService()->composeForTest($this->buildDrawing('#111111', 'transparent'), 'image/png');

        self::assertGreaterThan(0.9, $this->readLuminanceAt($composedBytes, 2, 2), 'the corner is white');
        self::assertLessThan(0.2, $this->readLuminanceAt($composedBytes, 50, 20));
    }

    public function testAnOpaquePictureAndOtherTypesPassUnchanged(): void
    {
        $opaqueBytes = $this->buildDrawing('white', '#336699');
        $service = $this->buildService();

        self::assertSame($opaqueBytes, $service->composeForTest($opaqueBytes, 'image/png'));
        self::assertSame('jpeg bytes', $service->composeForTest('jpeg bytes', 'image/jpeg'));
        $emptyBytes = $this->buildDrawing(null, 'transparent');
        self::assertSame($emptyBytes, $service->composeForTest($emptyBytes, 'image/png'), 'nothing visible: as it is');
    }

    protected function buildDrawing(?string $drawingColor, string $background): string
    {
        $imagick = new Imagick();
        $imagick->newImage(200, 40, new ImagickPixel($background));
        $imagick->setImageFormat('png');
        if ($background === 'transparent') {
            $imagick->setImageAlphaChannel(Imagick::ALPHACHANNEL_SET);
        }
        if ($drawingColor !== null) {
            $draw = new ImagickDraw();
            $draw->setFillColor(new ImagickPixel($drawingColor));
            $draw->rectangle(20, 10, 180, 30);
            $imagick->drawImage($draw);
        }
        return $imagick->getImageBlob();
    }

    protected function readLuminanceAt(string $pngBytes, int $x, int $y): float
    {
        $imagick = new Imagick();
        $imagick->readImageBlob($pngBytes);
        $color = $imagick->getImagePixelColor($x, $y)->getColor(1);
        return (0.2126 * $color['r'] + 0.7152 * $color['g'] + 0.0722 * $color['b']);
    }

    protected function buildService(): TransparentPictureAgentFilePicturesService
    {
        /** @var TransparentPictureAgentFilePicturesService $service */
        $service = (new ReflectionClass(TransparentPictureAgentFilePicturesService::class))->newInstanceWithoutConstructor();
        return $service;
    }
}

/** Opens the composition for the test */
class TransparentPictureAgentFilePicturesService extends AgentFilePicturesService
{
    public function composeForTest(string $pictureBytes, ?string $contentType): string
    {
        return $this->composeTransparentPictureForModel($pictureBytes, $contentType, 'media/1:512:test');
    }
}
