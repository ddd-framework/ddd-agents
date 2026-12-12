<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Files;

use DDD\Domain\AI\Entities\Files\AgentFileSinkContext;
use DDD\Domain\AI\Entities\Files\AgentFileToStore;
use DDD\Domain\AI\Entities\Files\AgentStoredFile;
use DDD\Domain\AI\Services\Files\AgentFileSink;

/** A sink that keeps what it was given and answers every file as stored under `drive/<n>` */
class RecordingAgentFileSink implements AgentFileSink
{
    /** @var AgentFileToStore[] */
    public array $storedFiles = [];

    public function storeFile(AgentFileToStore $agentFileToStore, AgentFileSinkContext $agentFileSinkContext): AgentStoredFile
    {
        $this->storedFiles[] = $agentFileToStore;
        $agentStoredFile = new AgentStoredFile();
        $agentStoredFile->state = AgentStoredFile::STATE_STORED;
        $agentStoredFile->path = $agentFileToStore->folderPath . '/' . $agentFileToStore->fileName;
        $agentStoredFile->reference = 'drive/' . count($this->storedFiles);
        return $agentStoredFile;
    }
}
