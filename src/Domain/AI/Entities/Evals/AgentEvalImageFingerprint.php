<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The perceptual fingerprint of one picture, for the picture check after an evaluation run
 * ({@see AgentEvalImagesAfterRunCheck}): two 64-bit hashes of the picture's SHAPE, so a logo stays recognisable after a
 * crop, a new margin, a background removed or added, another format, another size or other colours.
 *
 * The shape is the picture's ink: with a transparent background the opacity, else the distance of each pixel from the
 * background colour (the median of the border); white on transparent and black on white give the same ink. The ink is
 * cut to its bounding box, then reduced to 32 × 32 (`perceptualHash`: the signs of the low frequencies of a DCT against
 * their median) and to 9 × 8 (`differenceHash`: whether each cell is brighter than its right neighbour). The hashes
 * are hex strings of 16 characters; the aspect ratio of the bounding box is kept to name a mismatch.
 *
 * Built by {@see \DDD\Domain\AI\Services\Eval\AgentEvalImageFingerprintsService}.
 *
 * @phpstan-consistent-constructor
 */
class AgentEvalImageFingerprint extends ValueObject
{
    /** @var int The bits of each hash */
    public const int HASH_BITS = 64;

    /** @var string The perceptual (DCT) hash of the ink, 16 hex characters */
    public string $perceptualHash = '';

    /** @var string The difference hash of the ink, 16 hex characters */
    public string $differenceHash = '';

    /** @var float Width / height of the ink's bounding box */
    public float $aspectRatio = 1.0;

    /** @var int Width of the decoded picture in pixels */
    public int $width = 0;

    /** @var int Height of the decoded picture in pixels */
    public int $height = 0;

    /** @var bool Whether the ink was read from the transparency (else from the distance to the background colour) */
    public bool $isInkFromTransparency = false;

    /**
     * The similarity of two fingerprints between 0 and 1: one minus the share of differing bits over both hashes.
     * Identical shapes give 1, unrelated pictures about 0.5.
     */
    public function compareWith(AgentEvalImageFingerprint $otherFingerprint): float
    {
        $differingBits = static::countDifferingBits($this->perceptualHash, $otherFingerprint->perceptualHash)
            + static::countDifferingBits($this->differenceHash, $otherFingerprint->differenceHash);
        return round(1 - $differingBits / (2 * static::HASH_BITS), 4);
    }

    /** The bits two hex hashes differ in; a hash of another length counts every bit as differing. */
    public static function countDifferingBits(string $firstHash, string $secondHash): int
    {
        if (strlen($firstHash) !== 16 || strlen($secondHash) !== 16) {
            return static::HASH_BITS;
        }
        $differingBits = 0;
        for ($position = 0; $position < 16; $position++) {
            $differingBits += substr_count(decbin(hexdec($firstHash[$position]) ^ hexdec($secondHash[$position])), '1');
        }
        return $differingBits;
    }

    /** One line for a report: size, aspect ratio, both hashes. */
    public function toReportText(): string
    {
        return sprintf('%dx%d, ink %.2f:1, p%s d%s', $this->width, $this->height, $this->aspectRatio, $this->perceptualHash, $this->differenceHash);
    }
}
