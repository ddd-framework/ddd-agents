<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Chat;

use DDD\Domain\Base\Entities\ValueObject;

/** The head numbers of the admin list of chat conversations (over the filtered rows; "today" from midnight) */
class AgentConnectionChatConversationMetrics extends ValueObject
{
    /** @var int Conversations that run now (RUNNING or LASTING) */
    public int $running = 0;

    /** @var int Conversations with a message today */
    public int $today = 0;

    /** @var int Answers posted today */
    public int $answersToday = 0;

    /** @var int Messages read without a turn today */
    public int $silentlyReadToday = 0;

    /** @var int Corrections ("not for you") today */
    public int $correctionsToday = 0;

    /** @var float What the conversations cost today, in USD */
    public float $costTodayInUSD = 0.0;
}
