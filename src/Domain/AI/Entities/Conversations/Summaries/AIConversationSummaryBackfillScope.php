<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Summaries;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * Which conversations a run that writes missing display summaries works on
 * ({@see \DDD\Domain\AI\Services\Conversations\AIConversationsService::findConversationIdsForDisplaySummaryBackfill()}):
 * the root conversations a history list shows (not deleted, no sub-agent or supervisor conversation, no purpose a
 * customer never sees) that have a TEXT row of the owner or the assistant, narrowed by the fields below. Without
 * {@see $includeConversationsWithSummary} only those without a summary; with it every one whose title was not edited
 * by hand. Newest first. Every field left at its default narrows nothing.
 */
class AIConversationSummaryBackfillScope extends ValueObject
{
    /** @var int The default number of conversations one run takes at most */
    public const int DEFAULT_LIMIT = 100;

    /** @var int|null Only the conversations of this space; null = of every space and those without one */
    public ?int $agentSpaceId = null;

    /** @var int|null Only the conversations of this account; null = of every account */
    public ?int $accountId = null;

    /** @var int[] Only these conversations; empty = no restriction by id */
    public array $conversationIds = [];

    /** @var int At most this many conversations, newest first; 0 = all */
    public int $limit = self::DEFAULT_LIMIT;

    /**
     * @var bool false = only conversations without a summary; true = also those with one (a full rebuild), never one
     * whose title was edited by hand
     */
    public bool $includeConversationsWithSummary = false;

    /** @var DateTime|null Only conversations created at or after this moment; null = no lower bound */
    public ?DateTime $createdFrom = null;

    /** @var DateTime|null Only conversations created at or before this moment; null = no upper bound */
    public ?DateTime $createdUntil = null;

    /**
     * The conversation ids of the scope as positive, distinct integers.
     *
     * @return int[]
     */
    public function getNormalizedConversationIds(): array
    {
        $normalizedConversationIds = [];
        foreach ($this->conversationIds as $conversationId) {
            $conversationId = (int)$conversationId;
            if ($conversationId > 0) {
                $normalizedConversationIds[$conversationId] = $conversationId;
            }
        }
        return array_values($normalizedConversationIds);
    }
}
