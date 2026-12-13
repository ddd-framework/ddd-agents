<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultImage;
use DDD\Domain\AI\Exceptions\Conversations\AgentToolCallRefusedTemporarilyException;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\IssuesLogService;
use DDD\Infrastructure\Services\Service;
use Psr\Log\LogLevel;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Service\Attribute\Required;
use Throwable;

/**
 * The pictures of live workspaces ({@see AgentWorkspacePictureReader}): asks every reader in turn for a path. A read
 * the workspace cannot serve right now (its shell busy with a command of the same step, a runner that did not answer:
 * any failure but a refusal of the file) is tried again for a bounded few seconds
 * ({@see WORKSPACE_BUSY_READ_ATTEMPTS}); still failing, it is refused for now with
 * {@see WORKSPACE_BUSY_REFUSAL} ({@see AgentToolCallRefusedTemporarilyException}): never an internal error, nothing read.
 */
class AgentWorkspacePicturesService extends Service
{
    /** @var int How often a read the workspace cannot serve right now is tried, the first included */
    public const int WORKSPACE_BUSY_READ_ATTEMPTS = 4;

    /** @var int The pause before each further try */
    public const int WORKSPACE_BUSY_RETRY_PAUSE_MILLISECONDS = 750;

    /** The refusal of a workspace read that kept failing: the model calls again a moment later. */
    public const string WORKSPACE_BUSY_REFUSAL = 'The workspace is busy (a command of this step still holds it): its files could not be read just now. Call the tool again; nothing was read.';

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
            $toolResultImage = $this->readWorkspacePictureRetryingWhileBusy($agentWorkspacePictureReader, $callProvenance, $path, $maxEdgePixels);
            if ($toolResultImage !== null) {
                return $toolResultImage;
            }
        }
        return null;
    }

    /**
     * One reader's answer for a path; a failure other than a refusal of the file (a busy shell, a runner that did not
     * answer) is tried again up to {@see WORKSPACE_BUSY_READ_ATTEMPTS} times, then logged and refused for now.
     *
     * @throws AgentToolCallRefusedTemporarilyException the workspace kept failing to serve the read
     * @throws BadRequestException The file exists but cannot be shown
     */
    protected function readWorkspacePictureRetryingWhileBusy(
        AgentWorkspacePictureReader $agentWorkspacePictureReader,
        AgentToolCallProvenance $callProvenance,
        string $path,
        int $maxEdgePixels
    ): ?ToolResultImage {
        $lastFailure = null;
        for ($attempt = 1; $attempt <= static::WORKSPACE_BUSY_READ_ATTEMPTS; $attempt++) {
            if ($attempt > 1) {
                $this->pauseBeforeNextWorkspaceRead(static::WORKSPACE_BUSY_RETRY_PAUSE_MILLISECONDS);
            }
            try {
                return $agentWorkspacePictureReader->findWorkspacePictureForModel($callProvenance, $path, $maxEdgePixels);
            } catch (AgentToolCallRefusedTemporarilyException $temporaryRefusal) {
                $lastFailure = $temporaryRefusal;
            } catch (BadRequestException|NotFoundException|ForbiddenException $fileRefusal) {
                throw $fileRefusal;
            } catch (Throwable $readFailure) {
                $lastFailure = $readFailure;
            }
        }
        $this->logWorkspaceReadThatKeptFailing($lastFailure, $path);
        throw new AgentToolCallRefusedTemporarilyException(static::WORKSPACE_BUSY_REFUSAL);
    }

    protected function pauseBeforeNextWorkspaceRead(int $pauseMilliseconds): void
    {
        usleep($pauseMilliseconds * 1000);
    }

    protected function logWorkspaceReadThatKeptFailing(?Throwable $lastFailure, string $path): void
    {
        if ($lastFailure === null || $lastFailure instanceof AgentToolCallRefusedTemporarilyException) {
            return;
        }
        try {
            /** @var IssuesLogService $issuesLogService */
            $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
            $issuesLogService->logThrowable($lastFailure, LogLevel::WARNING, [
                'context' => 'workspace picture read',
                'attempts' => static::WORKSPACE_BUSY_READ_ATTEMPTS,
                'consequence' => 'refused for now, the model calls again',
            ]);
        } catch (Throwable) {
            error_log('AgentWorkspacePicturesService: a workspace picture read kept failing: ' . $lastFailure->getMessage());
        }
    }
}
