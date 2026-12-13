<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\Advisor;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultImage;
use DDD\Domain\AI\Services\Drives\AgentWorkspacePictureReader;
use Throwable;

/** A workspace whose reads fail with `$failure` for the first `$failingReads` asks, then answer `$picture`. */
class BusyWorkspacePictureReaderDouble implements AgentWorkspacePictureReader
{
    public int $reads = 0;

    public function __construct(public Throwable $failure, public int $failingReads, public ?ToolResultImage $picture = null)
    {
    }

    public function findWorkspacePictureForModel(AgentToolCallProvenance $callProvenance, string $path, int $maxEdgePixels): ?ToolResultImage
    {
        $this->reads++;
        if ($this->reads <= $this->failingReads) {
            throw $this->failure;
        }
        return $this->picture;
    }
}
