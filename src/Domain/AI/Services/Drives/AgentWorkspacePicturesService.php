<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultImage;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Services\Service;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Service\Attribute\Required;

/**
 * The pictures of live workspaces ({@see AgentWorkspacePictureReader}): asks every reader in turn for a path.
 */
class AgentWorkspacePicturesService extends Service
{
    /** @var string The path prefixes that name a workspace file first (before the drive is asked) */
    public const array WORKSPACE_PATH_PREFIXES = ['/workspace/', 'work/', 'drive/work/'];

    /** @var iterable<AgentWorkspacePictureReader> */
    protected iterable $agentWorkspacePictureReaders = [];

    /** @param iterable<AgentWorkspacePictureReader> $agentWorkspacePictureReaders */
    #[Required]
    public function setAgentWorkspacePictureReaders(
        #[AutowireIterator(AgentWorkspacePictureReader::TAG)]
        iterable $agentWorkspacePictureReaders
    ): void {
        $this->agentWorkspacePictureReaders = $agentWorkspacePictureReaders;
    }

    /** Whether a package reads workspace pictures here. */
    public function hasReaders(): bool
    {
        foreach ($this->agentWorkspacePictureReaders as $agentWorkspacePictureReader) {
            return true;
        }
        return false;
    }

    /** Whether the path names a scratch file of a workspace (asked there before the drive). */
    public static function namesWorkspaceFileFirst(string $path): bool
    {
        foreach (static::WORKSPACE_PATH_PREFIXES as $workspacePathPrefix) {
            if (str_starts_with(trim($path), $workspacePathPrefix)) {
                return true;
            }
        }
        return false;
    }

    /**
     * The picture at the path of the first reader that holds it; null when none does.
     *
     * @throws BadRequestException The file exists but cannot be shown
     */
    public function findWorkspacePictureForModel(AgentToolCallProvenance $callProvenance, string $path, int $maxEdgePixels): ?ToolResultImage
    {
        foreach ($this->agentWorkspacePictureReaders as $agentWorkspacePictureReader) {
            $toolResultImage = $agentWorkspacePictureReader->findWorkspacePictureForModel($callProvenance, $path, $maxEdgePixels);
            if ($toolResultImage !== null) {
                return $toolResultImage;
            }
        }
        return null;
    }
}
