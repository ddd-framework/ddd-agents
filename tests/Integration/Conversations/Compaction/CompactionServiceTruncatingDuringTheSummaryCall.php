<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\Compaction;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Compaction\AIConversationCompactionSummary;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Compaction\FixedSummaryCompactionServiceDouble;

/** The compaction service whose next summarizer call takes so long that the conversation is truncated meanwhile. */
class CompactionServiceTruncatingDuringTheSummaryCall extends FixedSummaryCompactionServiceDouble
{
    /** The index the truncation during the next summarizer call starts at; null = no truncation. */
    public ?int $truncateFromIndexDuringNextCall = null;

    protected function summarizeForCompaction(AIConversation $conversation, string $compactionInput): AIConversationCompactionSummary
    {
        if ($this->truncateFromIndexDuringNextCall !== null) {
            $truncatingRequestConversation = AIConversation::newInstance();
            $truncatingRequestConversation->id = (int)$conversation->id;
            $fromIndex = $this->truncateFromIndexDuringNextCall;
            $this->truncateFromIndexDuringNextCall = null;
            /** @var AIConversationMessagesService $aIConversationMessagesService */
            $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
            $aIConversationMessagesService->truncateFrom($truncatingRequestConversation, $fromIndex);
        }
        return parent::summarizeForCompaction($conversation, $compactionInput);
    }
}
