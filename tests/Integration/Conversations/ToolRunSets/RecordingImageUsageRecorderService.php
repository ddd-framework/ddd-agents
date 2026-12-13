<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\ToolRunSets;

use DDD\Domain\AI\Entities\ModelCalls\AIModelCall;
use DDD\Domain\AI\Entities\ModelCalls\AIModelCallUsage;
use DDD\Domain\AI\Services\AIModelCallUsageRecorderService;

/** A ledger that counts the bookings of image calls by the conversation they were billed for */
class RecordingImageUsageRecorderService extends AIModelCallUsageRecorderService
{
    /** @var array<int, int> bookings by conversation id (0 = none) */
    public array $bookingCountByConversationId = [];

    public function recordModelCallUsage(AIModelCall $aiModelCall, AIModelCallUsage $aiModelCallUsage): void
    {
        $conversationId = isset($aiModelCall->subjectEntity->id) ? (int)$aiModelCall->subjectEntity->id : 0;
        $this->bookingCountByConversationId[$conversationId] = ($this->bookingCountByConversationId[$conversationId] ?? 0) + 1;
    }
}
