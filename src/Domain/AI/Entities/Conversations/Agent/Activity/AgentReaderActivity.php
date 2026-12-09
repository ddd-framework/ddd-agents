<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Activity;

use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * What a reader who only looks sees of a running turn (an admin's inspection, the transcript of a chat connection):
 * the turn's step lines as the owner's chat builds them, without a narrator call
 * ({@see \DDD\Domain\AI\Services\Conversations\AgentActivityLinesService::findLinesForTurnWithoutNarrating()}), whether
 * the turn still runs and the background jobs of the conversation whose end is not reported yet.
 */
class AgentReaderActivity extends ValueObject
{
    /** @var int|null The message that started the turn the lines follow */
    public ?int $turnMessageId = null;

    /** @var bool Whether the turn still runs */
    public bool $turnRunning = false;

    /** @var AgentActivityLines The step lines of the turn in row order */
    public AgentActivityLines $elements;

    /** @var AgentBackgroundJobs The background jobs of the conversation's tree whose end is not reported yet, oldest first */
    public AgentBackgroundJobs $runningBackgroundJobs;
}
