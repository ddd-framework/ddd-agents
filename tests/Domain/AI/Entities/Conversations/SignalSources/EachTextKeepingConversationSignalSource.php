<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\SignalSources;

use DDD\Domain\AI\Entities\Conversations\SignalSources\ConversationSignalSource;
use DDD\Domain\AI\Entities\Conversations\SignalSources\ConversationSignalSourceDefaultAnswers;

/** Test enum: one platform source whose waiting rows keep each text, one that takes the newest. */
enum EachTextKeepingConversationSignalSource: string implements ConversationSignalSource
{
    use ConversationSignalSourceDefaultAnswers;

    case EACH_TEXT_KEPT = 'TEST_EACH_TEXT_KEPT';

    case NEWEST_TEXT_KEPT = 'TEST_NEWEST_TEXT_KEPT';

    public function isPickedUpByRunningTurn(): bool
    {
        return true;
    }

    public function keepsEachTextWhileWaiting(): bool
    {
        return $this === self::EACH_TEXT_KEPT;
    }
}
