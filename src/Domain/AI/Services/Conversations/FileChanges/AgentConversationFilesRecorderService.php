<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\FileChanges;

use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationDownloadedFiles;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileOrigin;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Service\Attribute\Required;
use Throwable;

/**
 * Where a downloading tool reports its stored files ({@see AgentConversationFilesRecorder}): the first registered
 * recorder of the host; without one nothing is recorded (a host without a drive). Never throws.
 */
class AgentConversationFilesRecorderService extends Service
{
    /** @var iterable<AgentConversationFilesRecorder> */
    protected iterable $agentConversationFilesRecorders = [];

    /** @param iterable<AgentConversationFilesRecorder> $agentConversationFilesRecorders */
    #[Required]
    public function setAgentConversationFilesRecorders(
        #[AutowireIterator(AgentConversationFilesRecorder::TAG)]
        iterable $agentConversationFilesRecorders
    ): void {
        $this->agentConversationFilesRecorders = $agentConversationFilesRecorders;
    }

    public function findRecorder(): ?AgentConversationFilesRecorder
    {
        foreach ($this->agentConversationFilesRecorders as $agentConversationFilesRecorder) {
            return $agentConversationFilesRecorder;
        }
        return null;
    }

    /** @return int the rows written; 0 without a recorder, without files or after a logged failure */
    public function recordDownloadedFiles(AgentConversationFileOrigin $agentConversationFileOrigin, AgentConversationDownloadedFiles $agentConversationDownloadedFiles): int
    {
        $agentConversationFilesRecorder = $this->findRecorder();
        if ($agentConversationFilesRecorder === null || $agentConversationDownloadedFiles->count() === 0) {
            return 0;
        }
        try {
            return $agentConversationFilesRecorder->recordDownloadedFiles($agentConversationFileOrigin, $agentConversationDownloadedFiles);
        } catch (Throwable $recordingFailure) {
            DDDService::instance()->getLogger()->warning('[AgentConversationFilesRecorder] downloaded files not recorded', [
                'aiConversationId' => $agentConversationFileOrigin->aiConversationId,
                'agentBackgroundJobId' => $agentConversationFileOrigin->agentBackgroundJobId,
                'fileCount' => $agentConversationDownloadedFiles->count(),
                'reason' => $recordingFailure::class . ': ' . mb_substr($recordingFailure->getMessage(), 0, 200),
            ]);
            return 0;
        }
    }
}
