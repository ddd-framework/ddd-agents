<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\AIConversationTurnBudget;
use DDD\Domain\AI\Entities\Conversations\AIConversation;

/** A turn budget whose current turn's task plan is finished or not, as the test sets it. */
class FinishedPlanTurnBudgetDouble extends AIConversationTurnBudget
{
    public static bool $taskPlanFinished = false;

    public static function isTaskPlanFinishedInCurrentTurn(AIConversation $conversation): bool
    {
        return static::$taskPlanFinished;
    }
}
