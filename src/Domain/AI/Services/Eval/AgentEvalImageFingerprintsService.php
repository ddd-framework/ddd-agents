<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Eval;

use DDD\Domain\AI\Entities\Evals\AgentEvalImageFingerprint;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Services\Service;
use DDD\Infrastructure\Untrusted\RasterImageDecoder;
use DDD\Infrastructure\Untrusted\SvgRasterizer;
use Imagick;
use ImagickPixel;
use Throwable;

/**
 * Builds the perceptual fingerprint of a picture ({@see AgentEvalImageFingerprint}) for the picture check after an
 * evaluation run. Raster pictures are decoded through Core's {@see RasterImageDecoder} (JPEG, PNG, GIF, WebP, HEIC), an
 * SVG is drawn as a PNG by Core's {@see SvgRasterizer} first. Pure computation on the bytes: nothing is stored.
 */
class AgentEvalImageFingerprintsService extends Service
{
    /** @var int The longest edge the picture is reduced to before its ink is read */
    public const int WORKING_EDGE_PIXELS = 256;

    /** @var int The longest edge an SVG is drawn at */
    public const int SVG_EDGE_PIXELS = 512;

    /** @var int The edge of the reduced ink the DCT hash reads */
    public const int DCT_EDGE = 32;

    /** @var int The low frequencies the DCT hash keeps per axis */
    public const int DCT_KEPT_FREQUENCIES = 8;

    /** @var float The ink a pixel must carry (0..1) to count for the bounding box */
    public const float INK_THRESHOLD = 0.2;

    /** @var float The share of clearly transparent pixels from which the ink is read from the transparency */
    public const float TRANSPARENT_SHARE_FOR_ALPHA_INK = 0.02;

    /**
     * The fingerprint of a picture's bytes. `$isFlattenedOntoWhite` lays a transparent picture onto white first, so its
     * ink is read from the colours instead of the transparency: a logo drawn on an opaque fill (a round emblem on a white
     * disc with transparent corners) has the outline of the fill as its transparency ink, not its drawing
     * ({@see AgentEvalImageChecksService::evaluateImage()} compares both readings).
     *
     * @throws BadRequestException when the bytes are no picture this service can decode
     */
    public function fingerprintBytes(string $bytes, bool $isFlattenedOntoWhite = false): AgentEvalImageFingerprint
    {
        if (static::looksLikeSvg($bytes)) {
            try {
                $rasterizedSvg = SvgRasterizer::rasterizeToPngOrThrow($bytes, static::SVG_EDGE_PIXELS);
            } catch (Throwable $rasterizeFailure) {
                throw new BadRequestException('The SVG could not be drawn: ' . $rasterizeFailure->getMessage());
            }
            $bytes = $rasterizedSvg->pngBytes;
        }
        try {
            $imagick = RasterImageDecoder::readBlob($bytes);
        } catch (Throwable $decodeFailure) {
            throw new BadRequestException('The bytes are no picture that can be decoded: ' . $decodeFailure->getMessage());
        }
        try {
            $imagick->setIteratorIndex(0);
            $imagick->autoOrient();
            if ($isFlattenedOntoWhite) {
                $flattenedImagick = static::flattenOntoWhite($imagick);
                $imagick->clear();
                $imagick = $flattenedImagick;
            }
            $width = $imagick->getImageWidth();
            $height = $imagick->getImageHeight();
            if ($width < 1 || $height < 1) {
                throw new BadRequestException('The picture has no pixels.');
            }
            if (max($width, $height) > static::WORKING_EDGE_PIXELS) {
                $imagick->thumbnailImage(static::WORKING_EDGE_PIXELS, static::WORKING_EDGE_PIXELS, true);
            }
            if (!$imagick->getImageAlphaChannel()) {
                $imagick->setImageAlphaChannel(Imagick::ALPHACHANNEL_SET);
            }
            $workingWidth = $imagick->getImageWidth();
            $workingHeight = $imagick->getImageHeight();
            $pixels = $imagick->exportImagePixels(0, 0, $workingWidth, $workingHeight, 'RGBA', Imagick::PIXEL_CHAR);
        } finally {
            $imagick->clear();
        }
        $agentEvalImageFingerprint = AgentEvalImageFingerprint::newInstance();
        $agentEvalImageFingerprint->width = $width;
        $agentEvalImageFingerprint->height = $height;
        $inkMap = $this->buildInkMap($pixels, $workingWidth, $workingHeight, $agentEvalImageFingerprint);
        [$left, $top, $right, $bottom] = $this->findInkBoundingBox($inkMap, $workingWidth, $workingHeight);
        $agentEvalImageFingerprint->aspectRatio = round(($right - $left + 1) / max(1, $bottom - $top + 1), 3);
        $agentEvalImageFingerprint->perceptualHash = $this->buildPerceptualHash($this->resampleInk($inkMap, $workingWidth, $left, $top, $right, $bottom, static::DCT_EDGE, static::DCT_EDGE));
        $agentEvalImageFingerprint->differenceHash = $this->buildDifferenceHash($this->resampleInk($inkMap, $workingWidth, $left, $top, $right, $bottom, 9, 8));
        return $agentEvalImageFingerprint;
    }

    /** The first frame of a picture laid onto an opaque white background (no transparency left) */
    public static function flattenOntoWhite(Imagick $imagick): Imagick
    {
        $flattenedImagick = new Imagick();
        $flattenedImagick->newImage($imagick->getImageWidth(), $imagick->getImageHeight(), new ImagickPixel('white'));
        $flattenedImagick->compositeImage($imagick, Imagick::COMPOSITE_OVER, 0, 0);
        $flattenedImagick->setImageAlphaChannel(Imagick::ALPHACHANNEL_REMOVE);
        return $flattenedImagick;
    }

    /** Whether the bytes are an SVG document (an XML or `<svg` start within the first kilobyte). */
    public static function looksLikeSvg(string $bytes): bool
    {
        $head = ltrim(substr($bytes, 0, 1024), "\xEF\xBB\xBF \t\r\n");
        return str_starts_with($head, '<svg') || (str_starts_with($head, '<?xml') && str_contains($head, '<svg'));
    }

    /**
     * The ink of every pixel (0..1, row by row): the opacity when the picture is transparent in a noticeable share of
     * its pixels, else the distance of the colour from the median border colour, scaled by the largest distance.
     *
     * @param int[] $pixels RGBA values, four per pixel
     * @return float[]
     */
    protected function buildInkMap(array $pixels, int $width, int $height, AgentEvalImageFingerprint $agentEvalImageFingerprint): array
    {
        $pixelCount = $width * $height;
        $transparentCount = 0;
        for ($pixelIndex = 0; $pixelIndex < $pixelCount; $pixelIndex++) {
            if ($pixels[$pixelIndex * 4 + 3] < 128) {
                $transparentCount++;
            }
        }
        $inkMap = [];
        if ($transparentCount / $pixelCount >= static::TRANSPARENT_SHARE_FOR_ALPHA_INK) {
            $agentEvalImageFingerprint->isInkFromTransparency = true;
            for ($pixelIndex = 0; $pixelIndex < $pixelCount; $pixelIndex++) {
                $inkMap[] = $pixels[$pixelIndex * 4 + 3] / 255;
            }
            return $inkMap;
        }
        [$backgroundRed, $backgroundGreen, $backgroundBlue] = $this->findBorderMedianColour($pixels, $width, $height);
        $largestDistance = 0.0;
        for ($pixelIndex = 0; $pixelIndex < $pixelCount; $pixelIndex++) {
            $distance = sqrt(
                ($pixels[$pixelIndex * 4] - $backgroundRed) ** 2
                + ($pixels[$pixelIndex * 4 + 1] - $backgroundGreen) ** 2
                + ($pixels[$pixelIndex * 4 + 2] - $backgroundBlue) ** 2
            );
            $inkMap[] = $distance;
            $largestDistance = max($largestDistance, $distance);
        }
        if ($largestDistance <= 0.0) {
            return array_fill(0, $pixelCount, 0.0);
        }
        foreach ($inkMap as $pixelIndex => $distance) {
            $inkMap[$pixelIndex] = $distance / $largestDistance;
        }
        return $inkMap;
    }

    /**
     * The median colour of the outermost pixel ring.
     *
     * @param int[] $pixels
     * @return int[] red, green, blue
     */
    protected function findBorderMedianColour(array $pixels, int $width, int $height): array
    {
        $reds = $greens = $blues = [];
        for ($x = 0; $x < $width; $x++) {
            foreach ([0, $height - 1] as $y) {
                $offset = ($y * $width + $x) * 4;
                $reds[] = $pixels[$offset];
                $greens[] = $pixels[$offset + 1];
                $blues[] = $pixels[$offset + 2];
            }
        }
        for ($y = 0; $y < $height; $y++) {
            foreach ([0, $width - 1] as $x) {
                $offset = ($y * $width + $x) * 4;
                $reds[] = $pixels[$offset];
                $greens[] = $pixels[$offset + 1];
                $blues[] = $pixels[$offset + 2];
            }
        }
        sort($reds);
        sort($greens);
        sort($blues);
        $middle = intdiv(count($reds), 2);
        return [$reds[$middle], $greens[$middle], $blues[$middle]];
    }

    /**
     * The bounding box of the pixels whose ink reaches {@see INK_THRESHOLD}; the whole picture when none does.
     *
     * @param float[] $inkMap
     * @return int[] left, top, right, bottom (inclusive)
     */
    protected function findInkBoundingBox(array $inkMap, int $width, int $height): array
    {
        $left = $width;
        $top = $height;
        $right = -1;
        $bottom = -1;
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                if ($inkMap[$y * $width + $x] < static::INK_THRESHOLD) {
                    continue;
                }
                $left = min($left, $x);
                $right = max($right, $x);
                $top = min($top, $y);
                $bottom = max($bottom, $y);
            }
        }
        if ($right < 0) {
            return [0, 0, $width - 1, $height - 1];
        }
        return [$left, $top, $right, $bottom];
    }

    /**
     * The ink of the bounding box reduced to `$targetWidth` × `$targetHeight` cells by averaging (row by row).
     *
     * @param float[] $inkMap
     * @return float[]
     */
    protected function resampleInk(array $inkMap, int $width, int $left, int $top, int $right, int $bottom, int $targetWidth, int $targetHeight): array
    {
        $boxWidth = $right - $left + 1;
        $boxHeight = $bottom - $top + 1;
        $sums = array_fill(0, $targetWidth * $targetHeight, 0.0);
        $counts = array_fill(0, $targetWidth * $targetHeight, 0);
        for ($y = $top; $y <= $bottom; $y++) {
            $cellY = min($targetHeight - 1, intdiv(($y - $top) * $targetHeight, $boxHeight));
            for ($x = $left; $x <= $right; $x++) {
                $cellX = min($targetWidth - 1, intdiv(($x - $left) * $targetWidth, $boxWidth));
                $cellIndex = $cellY * $targetWidth + $cellX;
                $sums[$cellIndex] += $inkMap[$y * $width + $x];
                $counts[$cellIndex]++;
            }
        }
        $cells = [];
        foreach ($sums as $cellIndex => $sum) {
            $cells[] = $counts[$cellIndex] > 0 ? $sum / $counts[$cellIndex] : 0.0;
        }
        // a box smaller than the grid leaves empty cells: they take the cell to their left (or above)
        foreach ($cells as $cellIndex => $cellValue) {
            if ($counts[$cellIndex] === 0) {
                $cells[$cellIndex] = $cellIndex % $targetWidth > 0 ? $cells[$cellIndex - 1] : ($cellIndex >= $targetWidth ? $cells[$cellIndex - $targetWidth] : 0.0);
            }
        }
        return $cells;
    }

    /**
     * The DCT hash of a 32 × 32 ink grid: the 8 × 8 lowest frequencies (without the constant one in the sum of the
     * median), one bit per frequency above the median.
     *
     * @param float[] $cells
     */
    protected function buildPerceptualHash(array $cells): string
    {
        $edge = static::DCT_EDGE;
        $kept = static::DCT_KEPT_FREQUENCIES;
        $cosines = [];
        for ($frequency = 0; $frequency < $kept; $frequency++) {
            for ($position = 0; $position < $edge; $position++) {
                $cosines[$frequency][$position] = cos((2 * $position + 1) * $frequency * M_PI / (2 * $edge));
            }
        }
        $rowTransformed = [];
        for ($y = 0; $y < $edge; $y++) {
            for ($frequencyX = 0; $frequencyX < $kept; $frequencyX++) {
                $sum = 0.0;
                for ($x = 0; $x < $edge; $x++) {
                    $sum += $cells[$y * $edge + $x] * $cosines[$frequencyX][$x];
                }
                $rowTransformed[$y][$frequencyX] = $sum;
            }
        }
        $coefficients = [];
        for ($frequencyY = 0; $frequencyY < $kept; $frequencyY++) {
            for ($frequencyX = 0; $frequencyX < $kept; $frequencyX++) {
                $sum = 0.0;
                for ($y = 0; $y < $edge; $y++) {
                    $sum += $rowTransformed[$y][$frequencyX] * $cosines[$frequencyY][$y];
                }
                $coefficients[] = $sum;
            }
        }
        $withoutConstant = array_slice($coefficients, 1);
        sort($withoutConstant);
        $median = ($withoutConstant[31] + $withoutConstant[32]) / 2;
        $bits = '';
        foreach ($coefficients as $coefficient) {
            $bits .= $coefficient > $median ? '1' : '0';
        }
        return static::bitsToHex($bits);
    }

    /**
     * The difference hash of a 9 × 8 ink grid: per row, whether each cell carries more ink than its right neighbour.
     *
     * @param float[] $cells
     */
    protected function buildDifferenceHash(array $cells): string
    {
        $bits = '';
        for ($y = 0; $y < 8; $y++) {
            for ($x = 0; $x < 8; $x++) {
                $bits .= $cells[$y * 9 + $x] > $cells[$y * 9 + $x + 1] ? '1' : '0';
            }
        }
        return static::bitsToHex($bits);
    }

    /** 64 bits as 16 hex characters. */
    public static function bitsToHex(string $bits): string
    {
        $hex = '';
        foreach (str_split($bits, 4) as $nibble) {
            $hex .= dechex((int)bindec($nibble));
        }
        return $hex;
    }
}
