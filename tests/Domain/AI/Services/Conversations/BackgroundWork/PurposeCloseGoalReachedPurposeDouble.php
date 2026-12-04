<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\BackgroundWork;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Purposes\AIConversationPurpose;

/** A purpose whose goal is reached after every settled turn: nothing to reconcile, the goal is durable, the conversation should close. */
class PurposeCloseGoalReachedPurposeDouble extends AIConversationPurpose
{
    /** How often the durable goal was recorded. */
    public int $goalRecordedCount = 0;

    public function reconcileTaskPlanAtSettledTurn(AIConversation $conversation): bool
    {
        return false;
    }

    public function shouldCloseConversationAfterSettledTurn(AIConversation $conversation): bool
    {
        return true;
    }

    public function completePurposeGoalAndConfirmItIsDurable(AIConversation $conversation): bool
    {
        $this->goalRecordedCount++;
        return true;
    }
}
