<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\ToolRunSets;

use DDD\Domain\AI\Entities\Files\AgentFileSinkContext;
use DDD\Domain\AI\Entities\Files\AgentFileToStore;
use DDD\Domain\AI\Entities\Files\AgentStoredFile;
use DDD\Domain\AI\Services\Files\AgentFileSinksService;

/**
 * The sink's `storeFile()` as the set run reaches it: counts the writes and how many ran at once (a write takes
 * `$writeSeconds`), so a test sees every picture landing through the sink and never more writes at once than the
 * sink's limit
 */
class CountingAgentFileSinksService extends AgentFileSinksService
{
    public float $writeSeconds = 0.02;

    public int $storedFileCount = 0;

    public int $writesInFlight = 0;

    public int $maxWritesInFlight = 0;

    /** @var string[] the wished paths of the stored files (`<folder>/<name>`), in order */
    public array $storedPaths = [];

    public function storeFile(AgentFileToStore $agentFileToStore, AgentFileSinkContext $agentFileSinkContext): AgentStoredFile
    {
        $this->writesInFlight++;
        $this->maxWritesInFlight = max($this->maxWritesInFlight, $this->writesInFlight);
        try {
            usleep((int)($this->writeSeconds * 1_000_000));
            $this->storedFileCount++;
            $this->storedPaths[] = $agentFileToStore->folderPath . '/' . $agentFileToStore->fileName;
            $agentStoredFile = new AgentStoredFile();
            $agentStoredFile->state = AgentStoredFile::STATE_STORED;
            $agentStoredFile->reference = 'drive/' . (900 + $this->storedFileCount);
            $agentStoredFile->path = $agentFileToStore->fileName;
            return $agentStoredFile;
        } finally {
            $this->writesInFlight--;
        }
    }
}
