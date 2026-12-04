<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\BackgroundWork;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;

/** The waiting resuming ends of the short wait: one scripted count per read, the sources asked are kept. */
class ShortWaitMessagesServiceDouble extends AIConversationMessagesService
{
    /** @var int[] the counts the reads answer, in order (the last one repeats) */
    public array $waitingCounts = [0];

    /** @var array<int, string[]> the source lists asked, one per read */
    public array $askedSourceLists = [];

    public function __construct()
    {
        // The parent service is container-managed and holds no constructor state.
    }

    public function countSignalsWaitingForRunningTurnOfSources(AIConversation $conversation, array $signalSources): int
    {
        $this->askedSourceLists[] = $signalSources;
        return count($this->waitingCounts) > 1 ? array_shift($this->waitingCounts) : $this->waitingCounts[0];
    }
}
