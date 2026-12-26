<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\MessageHandlers;

use DDD\Domain\AI\MessageHandlers\AIConversationSummarizeHandler;
use DDD\Domain\Base\Entities\MessageHandlers\AppMessage;

/** The summarize handler without its auth step (the test sets no account): everything after it runs for real. */
class SummarizeHandlerWithoutAuthDouble extends AIConversationSummarizeHandler
{
    /** The conversations of these tests are open: no row is read for the private mark */
    protected function isConversationContentPrivate(int $aiConversationId): bool
    {
        return false;
    }

    protected function isConversationContentLocked(int $aiConversationId): bool
    {
        return false;
    }

    protected function setAuthAccountFromMessage(AppMessage $appMessage): void
    {
    }
}
