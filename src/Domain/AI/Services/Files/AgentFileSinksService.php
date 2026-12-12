<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Files;

use DDD\Domain\AI\Entities\Files\AgentFileSinkContext;
use DDD\Domain\AI\Entities\Files\AgentFileToStore;
use DDD\Domain\AI\Entities\Files\AgentStoredFile;
use DDD\Infrastructure\Services\Service;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Service\Attribute\Required;

/**
 * The registry of the file sinks ({@see AgentFileSink}, every service carrying the tag): the first one keeps the files
 * the tools make. A host with a sink of its own registers it first (or overrides the module's at the same path).
 */
class AgentFileSinksService extends Service
{
    /** @var iterable<AgentFileSink> */
    protected iterable $agentFileSinks = [];

    /** @param iterable<AgentFileSink> $agentFileSinks */
    #[Required]
    public function setAgentFileSinks(
        #[AutowireIterator(AgentFileSink::TAG)]
        iterable $agentFileSinks
    ): void {
        $this->agentFileSinks = $agentFileSinks;
    }

    /** The sink that keeps the files; null when no file store module is installed */
    public function findFileSink(): ?AgentFileSink
    {
        foreach ($this->agentFileSinks as $agentFileSink) {
            return $agentFileSink;
        }
        return null;
    }

    /** Whether a sink is installed */
    public function hasFileSink(): bool
    {
        return $this->findFileSink() !== null;
    }

    /** Keeps the file through the sink; a refused answer when none is installed */
    public function storeFile(AgentFileToStore $agentFileToStore, AgentFileSinkContext $agentFileSinkContext): AgentStoredFile
    {
        $agentFileSink = $this->findFileSink();
        if ($agentFileSink === null) {
            return AgentStoredFile::refused('no file store is installed here, so there is no drive to keep the file in');
        }
        return $agentFileSink->storeFile($agentFileToStore, $agentFileSinkContext);
    }
}
