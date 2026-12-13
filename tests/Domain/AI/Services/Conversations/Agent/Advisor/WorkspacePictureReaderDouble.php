<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\Advisor;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultImage;
use DDD\Domain\AI\Services\Drives\AgentWorkspacePictureReader;

/** A workspace that holds the pictures of `$picturesByPath` and records every path it was asked for. */
class WorkspacePictureReaderDouble implements AgentWorkspacePictureReader
{
    /** @var array<string, ToolResultImage> */
    public array $picturesByPath = [];

    /** @var string[] */
    public array $askedPaths = [];

    public function findWorkspacePictureForModel(AgentToolCallProvenance $callProvenance, string $path, int $maxEdgePixels): ?ToolResultImage
    {
        $this->askedPaths[] = $path;
        return $this->picturesByPath[$path] ?? null;
    }
}
