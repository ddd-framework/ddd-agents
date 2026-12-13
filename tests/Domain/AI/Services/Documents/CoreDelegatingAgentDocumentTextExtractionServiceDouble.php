<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Documents;

use DDD\Infrastructure\Services\DocumentTextExtractionService;

/**
 * The extraction with Core's {@see DocumentTextExtractionService} given by the test (no container): counts the
 * documents Core read; `$coreDocumentTextExtractionUsed` false stands for a host that switches the delegation off.
 */
class CoreDelegatingAgentDocumentTextExtractionServiceDouble extends AgentDocumentTextExtractionServiceDouble
{
    public ?DocumentTextExtractionService $coreDocumentTextExtractionService = null;

    public bool $coreDocumentTextExtractionUsed = true;

    public int $documentsReadByCore = 0;

    protected function isCoreDocumentTextExtractionUsed(): bool
    {
        return $this->coreDocumentTextExtractionUsed && parent::isCoreDocumentTextExtractionUsed();
    }

    protected function resolveCoreDocumentTextExtractionService(): ?DocumentTextExtractionService
    {
        if ($this->coreDocumentTextExtractionService !== null) {
            $this->documentsReadByCore++;
        }
        return $this->coreDocumentTextExtractionService;
    }
}
