<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Drives\FileSearch;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFile;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindAnswer;
use DDD\Domain\AI\Services\Documents\AgentDocumentTextExtractionService;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;

/** The files package that counts the first pages `findFiles` reads instead of reading them */
class FirstPageCountingAgentFilesMCPPackage extends AgentFilesMCPPackage
{
    public int $firstPageReadCount = 0;

    protected function addFirstPageLines(
        AgentDriveFindAnswer $agentDriveFindAnswer,
        AgentDriveFile $fileHit,
        AgentDriveStoresService $agentDriveStoresService,
        AgentDocumentTextExtractionService $agentDocumentTextExtractionService,
        AgentToolCallProvenance $callProvenance
    ): void {
        $this->firstPageReadCount++;
    }
}
