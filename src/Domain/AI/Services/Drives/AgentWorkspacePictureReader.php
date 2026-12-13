<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultImage;
use DDD\Domain\AI\Exceptions\Conversations\AgentToolCallRefusedTemporarilyException;
use DDD\Infrastructure\Exceptions\BadRequestException;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Reads a picture from a package's live workspace (the sandbox's /workspace) for a tool that names files by path, so a
 * picture a shell step rendered a moment ago (`work/<conversation>/check-1.png`, not saved to the drive yet) can be
 * looked at like a drive file. Every service carrying the tag is asked in turn ({@see AgentWorkspacePicturesService});
 * `consultAdvisor` asks it for paths the drive does not hold.
 */
#[AutoconfigureTag(AgentWorkspacePictureReader::TAG)]
interface AgentWorkspacePictureReader
{
    public const string TAG = 'ai.agent_workspace_picture_reader';

    /**
     * The picture at `$path` in the call's workspace, rendered for a model with the long edge at most
     * `$maxEdgePixels`; null when the path is no file of this workspace (or the package has none here): the next reader
     * or the caller's own "not found" answers.
     *
     * @throws BadRequestException The file exists but cannot be shown (empty, too large, no raster picture)
     * @throws AgentToolCallRefusedTemporarilyException The workspace cannot serve the read right now (its shell is busy):
     *     the caller tries again a few times, then refuses the call for now
     */
    public function findWorkspacePictureForModel(AgentToolCallProvenance $callProvenance, string $path, int $maxEdgePixels): ?ToolResultImage;
}
