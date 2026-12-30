<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Summaries;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationSummary;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use Throwable;

/**
 * The conversations service with its model call and its summary write replaced: the model answers
 * {@see $scriptedModelSummary} (or throws {@see $modelFailure}) and counts its calls; a summary write is recorded in
 * {@see $persistedSummaries} instead of reaching the database; the realtime ping is left out.
 */
class AIConversationsServiceDisplaySummaryDouble extends AIConversationsService
{
    public ?AIConversationSummary $scriptedModelSummary = null;

    public ?Throwable $modelFailure = null;

    public int $modelCallCount = 0;

    /** @var AIConversationSummary[] The summaries written, in order */
    public array $persistedSummaries = [];

    protected function generateDisplaySummaryWithModel(AIConversation $conversation, bool $forceFullRebuild): AIConversationSummary
    {
        $this->modelCallCount++;
        if ($this->modelFailure !== null) {
            throw $this->modelFailure;
        }
        return $this->scriptedModelSummary ?? new AIConversationSummary();
    }

    protected function persistSummaryUnlessTruncated(AIConversation $conversation, int $newestMessageIndex): bool
    {
        $this->persistSummary($conversation);
        return true;
    }

    protected function persistSummary(AIConversation $conversation): void
    {
        $this->persistedSummaries[] = clone $conversation->summary;
    }

    protected function publishSummaryUpdatedSignalBestEffort(AIConversation $conversation): void
    {
    }
}
