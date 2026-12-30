<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\Compaction;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationSummary;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Infrastructure\Services\DDDService;

/** The conversations service with a scripted display summary; the conversation may be truncated during the model call. */
class ConversationsServiceTruncatingDuringTheSummaryCall extends AIConversationsService
{
    /** The index the truncation during the next summary call starts at; null = no truncation. */
    public ?int $truncateFromIndexDuringNextCall = null;

    /** @var bool[] Per summary call whether a previous summary was handed to the model */
    public array $previousSummaryGivenPerCall = [];

    protected function generateDisplaySummaryWithModel(AIConversation $conversation, bool $forceFullRebuild): AIConversationSummary
    {
        $this->previousSummaryGivenPerCall[] = isset($conversation->summary);
        if ($this->truncateFromIndexDuringNextCall !== null) {
            $truncatingRequestConversation = AIConversation::newInstance();
            $truncatingRequestConversation->id = (int)$conversation->id;
            $fromIndex = $this->truncateFromIndexDuringNextCall;
            $this->truncateFromIndexDuringNextCall = null;
            /** @var AIConversationMessagesService $aIConversationMessagesService */
            $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
            $aIConversationMessagesService->truncateFrom($truncatingRequestConversation, $fromIndex);
        }
        $summary = AIConversationSummary::newInstance();
        $summary->title = 'title of the model';
        $summary->text = 'text of the model';
        return $summary;
    }
}
