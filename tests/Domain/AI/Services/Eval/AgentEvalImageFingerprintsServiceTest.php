<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Eval;

use DDD\Domain\AI\Entities\Evals\AgentEvalImageExpectation;
use DDD\Domain\AI\Entities\Evals\AgentEvalImageFingerprint;
use DDD\Domain\AI\Services\Eval\AgentEvalImageFingerprintsService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\UnitTestCase;
use Imagick;
use ImagickDraw;
use ImagickPixel;

/**
 * The perceptual fingerprint of the picture check: the same shape stays above the default threshold across format,
 * size, margin, background and colour; a different shape falls far below it.
 */
class AgentEvalImageFingerprintsServiceTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!extension_loaded('imagick')) {
            $this->markTestSkipped('needs ext-imagick');
        }
    }

    /**
     * A logo-like picture: a bar, a circle and a triangle in `$inkColour`, or (with `$isSecondShape`) a different
     * arrangement; `$background` `none` = transparent.
     */
    protected function drawPicture(int $width, int $height, string $background, string $inkColour, int $margin, string $format, bool $isSecondShape = false): string
    {
        $imagick = new Imagick();
        $imagick->newImage($width, $height, new ImagickPixel($background));
        $draw = new ImagickDraw();
        $draw->setFillColor(new ImagickPixel($inkColour));
        $innerWidth = $width - 2 * $margin;
        $innerHeight = $height - 2 * $margin;
        if (!$isSecondShape) {
            $draw->rectangle($margin, $margin, $margin + $innerWidth * 0.3, $margin + $innerHeight);
            $draw->circle($margin + $innerWidth * 0.6, $margin + $innerHeight * 0.5, $margin + $innerWidth * 0.6, $margin + $innerHeight * 0.1);
            $draw->polygon([
                ['x' => $margin + $innerWidth * 0.8, 'y' => $margin + $innerHeight],
                ['x' => $margin + $innerWidth, 'y' => $margin + $innerHeight],
                ['x' => $margin + $innerWidth * 0.9, 'y' => $margin],
            ]);
        } else {
            $draw->rectangle($margin, $margin, $margin + $innerWidth, $margin + $innerHeight * 0.2);
            $draw->rectangle($margin + $innerWidth * 0.4, $margin, $margin + $innerWidth * 0.6, $margin + $innerHeight);
            $draw->circle($margin + $innerWidth * 0.15, $margin + $innerHeight * 0.75, $margin + $innerWidth * 0.15, $margin + $innerHeight * 0.55);
        }
        $imagick->drawImage($draw);
        $imagick->setImageFormat($format);
        return $imagick->getImageBlob();
    }

    protected function fingerprint(string $bytes): AgentEvalImageFingerprint
    {
        /** @var AgentEvalImageFingerprintsService $agentEvalImageFingerprintsService */
        $agentEvalImageFingerprintsService = DDDService::instance()->getService(AgentEvalImageFingerprintsService::class);
        return $agentEvalImageFingerprintsService->fingerprintBytes($bytes);
    }

    public function testTheSameShapeIsRecognisedAcrossFormatSizeMarginBackgroundAndColour(): void
    {
        $original = $this->fingerprint($this->drawPicture(600, 200, 'none', 'black', 10, 'png'));
        $variants = [
            'white background, jpeg' => $this->drawPicture(600, 200, 'white', 'black', 10, 'jpeg'),
            'small, wide margin' => $this->drawPicture(240, 100, 'white', 'black', 10, 'png'),
            'white on transparent' => $this->drawPicture(600, 200, 'none', 'white', 40, 'png'),
            'blue on yellow' => $this->drawPicture(900, 300, '#ffdd00', '#0055aa', 60, 'png'),
        ];
        foreach ($variants as $variantName => $variantBytes) {
            $this->assertGreaterThanOrEqual(
                AgentEvalImageExpectation::DEFAULT_MIN_SIMILARITY,
                $original->compareWith($this->fingerprint($variantBytes)),
                $variantName
            );
        }
        $this->assertSame(1.0, $original->compareWith($original));
    }

    public function testADifferentShapeFallsBelowTheThreshold(): void
    {
        $original = $this->fingerprint($this->drawPicture(600, 200, 'white', 'black', 10, 'png'));
        $otherShape = $this->fingerprint($this->drawPicture(600, 200, 'white', 'black', 10, 'png', true));
        $this->assertLessThan(0.7, $original->compareWith($otherShape));
    }

    public function testBytesThatAreNoPictureAreRefused(): void
    {
        $this->expectException(BadRequestException::class);
        $this->fingerprint('%PDF-1.4 not a picture');
    }

    public function testHashesDifferByTheirBits(): void
    {
        $this->assertSame(0, AgentEvalImageFingerprint::countDifferingBits('00000000000000ff', '00000000000000ff'));
        $this->assertSame(8, AgentEvalImageFingerprint::countDifferingBits('00000000000000ff', '0000000000000000'));
        $this->assertSame(64, AgentEvalImageFingerprint::countDifferingBits('', '0000000000000000'));
    }
}
