<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\MessageHandlers;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\Base\Entities\Entity;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Summaries\AIConversationsServiceDisplaySummaryDouble;
use Throwable;

/**
 * The conversations service of a summarize job that fails outside the model call: `find()` answers
 * {@see $conversationToFind}, the scope allows automation, and the summary generation throws {@see $jobFailure}
 * (e.g. the preload of the messages or the budget bypass failed) before a model call could store a fallback.
 */
class AIConversationsServiceFailingSummarizeJobDouble extends AIConversationsServiceDisplaySummaryDouble
{
    public ?AIConversation $conversationToFind = null;

    public ?Throwable $jobFailure = null;

    public function find(string|int|null $entityId, bool $useEntityRegistrCache = true): ?Entity
    {
        return $this->conversationToFind;
    }

    public function refusesAutomationForConversation(AIConversation $conversation, string $operation): bool
    {
        return false;
    }

    public function generateAndPersistSummary(AIConversation $conversation, bool $async = false, bool $forceFullRebuild = false): void
    {
        if ($this->jobFailure !== null) {
            throw $this->jobFailure;
        }
        parent::generateAndPersistSummary($conversation, $async, $forceFullRebuild);
    }
}
