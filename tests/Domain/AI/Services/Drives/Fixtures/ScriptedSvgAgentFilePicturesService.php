<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures;

use DDD\Domain\AI\Services\Drives\AgentFilePicturesService;

/**
 * The picture service with a scripted SVG rasteriser: the reason it is unavailable (null = available) and the PNG it
 * draws (null = it refuses). Records the SVG bytes and the edge it was handed, so a test sees what reached the
 * rasteriser without rsvg-convert on the machine.
 */
class ScriptedSvgAgentFilePicturesService extends AgentFilePicturesService
{
    public ?string $scriptedUnavailabilityReason = null;

    public ?string $scriptedPngBytes = null;

    /** @var string[] The SVG bytes the rasteriser was handed, in order */
    public array $rasterisedSvgBytes = [];

    /** @var int[] The edges the rasteriser was asked for, in order */
    public array $rasterisedEdges = [];

    public function findSvgRasterizerUnavailabilityReason(): ?string
    {
        return $this->scriptedUnavailabilityReason;
    }

    protected function rasterizeSvgToPng(string $svgBytes, int $maxEdgePixels): ?string
    {
        $this->rasterisedSvgBytes[] = $svgBytes;
        $this->rasterisedEdges[] = $maxEdgePixels;
        return $this->scriptedPngBytes;
    }
}
