<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\MCPPackages\ToolCallImageReference;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultImage;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use DDD\Infrastructure\Untrusted\RasterImageDecoder;
use Imagick;
use ImagickDraw;
use ImagickPixel;
use Throwable;

/**
 * Many pictures as ONE image for the model's eyes (`viewImages` in its sheet layout): the pictures, already rendered
 * for the model (decoded by Core's pinned decoder, re-encoded), are scaled into the tiles of a grid, each with its
 * number under it, on a white sheet whose long edge stays within {@see SHEET_MAX_EDGE_PIXELS}. Checking 30 pictures is
 * one picture in the context instead of 30.
 */
class AgentContactSheetService extends Service
{
    /** @var int The longest edge of a sheet, in pixels */
    public const int SHEET_MAX_EDGE_PIXELS = 2048;

    /** @var int The largest tile edge, in pixels (fewer pictures get larger tiles up to this) */
    public const int TILE_MAX_EDGE_PIXELS = 512;

    /** @var int The height of the number band under each tile, in pixels */
    public const int LABEL_BAND_PIXELS = 28;

    /** @var int The JPEG quality of a sheet */
    public const int SHEET_JPEG_QUALITY = 82;

    /**
     * @var bool Whether this process has logged that ImageMagick draws no text (a property of the host's ImageMagick,
     *     the same for every scope: logged once per process, not per tile)
     */
    protected static bool $isTextRenderingUnavailableLogged = false;

    /** The columns of a sheet of `$pictureCount` pictures: a near-square grid */
    public static function findColumnCount(int $pictureCount): int
    {
        return max(1, (int)ceil(sqrt(max(1, $pictureCount))));
    }

    /** The tile edge of a sheet of `$columnCount` columns and `$rowCount` rows within {@see SHEET_MAX_EDGE_PIXELS} */
    public static function findTileEdgePixels(int $columnCount, int $rowCount): int
    {
        $byWidth = intdiv(self::SHEET_MAX_EDGE_PIXELS, max(1, $columnCount));
        $byHeight = intdiv(self::SHEET_MAX_EDGE_PIXELS, max(1, $rowCount)) - self::LABEL_BAND_PIXELS;
        return max(32, min(self::TILE_MAX_EDGE_PIXELS, $byWidth, $byHeight));
    }

    /**
     * The sheet of the pictures, tile k numbered k (1-based, row by row). A tile that cannot be decoded stays empty
     * with its number crossed out (`✗`); no picture decodable at all is refused.
     *
     * @param string[] $picturesBase64 the pictures as rendered for the model (base64 of PNG / JPEG / WebP), in order
     * @throws BadRequestException
     */
    public function composeContactSheet(array $picturesBase64): ToolResultImage
    {
        $pictureCount = count($picturesBase64);
        if ($pictureCount === 0) {
            throw new BadRequestException('A contact sheet needs at least one picture.');
        }
        $columnCount = static::findColumnCount($pictureCount);
        $rowCount = (int)ceil($pictureCount / $columnCount);
        $tileEdgePixels = static::findTileEdgePixels($columnCount, $rowCount);
        $cellHeightPixels = $tileEdgePixels + self::LABEL_BAND_PIXELS;
        $sheet = new Imagick();
        $sheet->newImage($columnCount * $tileEdgePixels, $rowCount * $cellHeightPixels, new ImagickPixel('white'));
        $decodedCount = 0;
        foreach (array_values($picturesBase64) as $position => $pictureBase64) {
            $cellLeft = ($position % $columnCount) * $tileEdgePixels;
            $cellTop = intdiv($position, $columnCount) * $cellHeightPixels;
            $decoded = $this->placeTile($sheet, (string)$pictureBase64, $cellLeft, $cellTop, $tileEdgePixels);
            $decodedCount += $decoded ? 1 : 0;
            $this->drawTileNumber($sheet, ($position + 1) . ($decoded ? '' : ' ✗'), $cellLeft, $cellTop + $tileEdgePixels, $tileEdgePixels);
        }
        if ($decodedCount === 0) {
            $sheet->clear();
            throw new BadRequestException('None of the pictures could be drawn on a contact sheet.');
        }
        RasterImageDecoder::setOutputFormat($sheet, 'jpeg');
        $sheet->setImageCompressionQuality(self::SHEET_JPEG_QUALITY);
        $sheetBytes = $sheet->getImageBlob();
        $toolResultImage = new ToolResultImage();
        $toolResultImage->base64Data = base64_encode($sheetBytes);
        $toolResultImage->mimeType = 'image/jpeg';
        $toolResultImage->width = $sheet->getImageWidth();
        $toolResultImage->height = $sheet->getImageHeight();
        $toolResultImage->byteSize = strlen($sheetBytes);
        $toolResultImage->sha256 = hash('sha256', $sheetBytes);
        $toolResultImage->sourceStore = ToolCallImageReference::SOURCE_STORE_INLINE;
        $sheet->clear();
        return $toolResultImage;
    }

    /** One picture scaled into its tile, centred; false when it cannot be decoded (the tile stays white) */
    protected function placeTile(Imagick $sheet, string $pictureBase64, int $cellLeft, int $cellTop, int $tileEdgePixels): bool
    {
        $pictureBytes = base64_decode($pictureBase64, true);
        if ($pictureBytes === false || $pictureBytes === '') {
            return false;
        }
        try {
            $picture = RasterImageDecoder::readBlob($pictureBytes);
            $picture->setImageBackgroundColor(new ImagickPixel('white'));
            $flattened = $picture->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
            $flattened->thumbnailImage($tileEdgePixels, $tileEdgePixels, true);
            $sheet->compositeImage(
                $flattened,
                Imagick::COMPOSITE_OVER,
                $cellLeft + intdiv($tileEdgePixels - $flattened->getImageWidth(), 2),
                $cellTop + intdiv($tileEdgePixels - $flattened->getImageHeight(), 2)
            );
            $flattened->clear();
            $picture->clear();
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * The number under a tile; a sheet without a usable font keeps its tiles and the text names their order. Where
     * ImageMagick draws no text (built without Freetype, no font: `text-rendering` UNAVAILABLE in Core's
     * `app:untrusted-input:check-runtime`) the numbers are left out and the process logs it once.
     */
    protected function drawTileNumber(Imagick $sheet, string $label, int $cellLeft, int $bandTop, int $tileEdgePixels): void
    {
        try {
            $this->annotateTileNumber($sheet, $label, $cellLeft, $bandTop, $tileEdgePixels);
        } catch (Throwable $textRenderingFailure) {
            // no font on this host: the numbers are in the tool's text, row by row
            $this->logTextRenderingUnavailableOnce($textRenderingFailure);
        }
    }

    /** Draws the number of a tile into its band */
    protected function annotateTileNumber(Imagick $sheet, string $label, int $cellLeft, int $bandTop, int $tileEdgePixels): void
    {
        $imagickDraw = new ImagickDraw();
        $imagickDraw->setFillColor(new ImagickPixel('black'));
        $imagickDraw->setFontSize(self::LABEL_BAND_PIXELS - 8);
        $imagickDraw->setTextAlignment(Imagick::ALIGN_CENTER);
        $sheet->annotateImage($imagickDraw, $cellLeft + intdiv($tileEdgePixels, 2), $bandTop + self::LABEL_BAND_PIXELS - 7, 0, $label);
    }

    /** Logs the first text-rendering failure of this process; later ones stay silent */
    protected function logTextRenderingUnavailableOnce(Throwable $textRenderingFailure): void
    {
        if (static::$isTextRenderingUnavailableLogged) {
            return;
        }
        static::$isTextRenderingUnavailableLogged = true;
        $this->writeTextRenderingUnavailableLog(
            '[AgentDrive] contact sheets carry no tile numbers: ImageMagick draws no text here (build it with Freetype and install a font package)',
            mb_substr($textRenderingFailure->getMessage(), 0, 300)
        );
    }

    /** Writes the one log line; a logger failure never costs the sheet */
    protected function writeTextRenderingUnavailableLog(string $logMessage, string $reason): void
    {
        try {
            DDDService::instance()->getLogger()->warning($logMessage, ['reason' => $reason]);
        } catch (Throwable) {
            // no logger in this process: the sheet is still returned
        }
    }
}
