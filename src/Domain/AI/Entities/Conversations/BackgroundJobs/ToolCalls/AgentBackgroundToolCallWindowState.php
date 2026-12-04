<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\BackgroundJobs\ToolCalls;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * What the turn reads of a background tool call inside the detach window
 * ({@see \DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls\AgentToolCallBackgroundJobsService::readWindowState()}):
 * the end stamp of the stored outcome and the stamp of a stop.
 *
 * @phpstan-consistent-constructor
 */
class AgentBackgroundToolCallWindowState extends ValueObject
{
    /** @var DateTime|null When the outcome was stored; null while the call runs */
    public ?DateTime $endedAt = null;

    /** @var DateTime|null When the call was stopped; null when nobody stopped it */
    public ?DateTime $cancelledAt = null;

    /**
     * The state from the two stamps as the database returns them.
     *
     * @param string|null $endedAt The stored `endedAt` column
     * @param string|null $cancelledAt The stored `cancelledAt` column
     * @return static
     */
    public static function fromStoredStamps(?string $endedAt, ?string $cancelledAt): static
    {
        $agentBackgroundToolCallWindowState = new static();
        $agentBackgroundToolCallWindowState->endedAt = self::parseStoredStamp($endedAt);
        $agentBackgroundToolCallWindowState->cancelledAt = self::parseStoredStamp($cancelledAt);
        return $agentBackgroundToolCallWindowState;
    }

    /**
     * One stored stamp as a moment; a stamp in a format the parser does not know still counts as set (now).
     *
     * @param string|null $storedStamp
     * @return DateTime|null
     */
    protected static function parseStoredStamp(?string $storedStamp): ?DateTime
    {
        if ($storedStamp === null) {
            return null;
        }
        $parsedStamp = DateTime::fromString($storedStamp);
        if ($parsedStamp instanceof DateTime) {
            return $parsedStamp;
        }
        $timestamp = strtotime($storedStamp);
        return DateTime::fromTimestamp($timestamp !== false ? $timestamp : time());
    }

    /**
     * Whether the outcome is stored.
     *
     * @return bool
     */
    public function hasEnded(): bool
    {
        return $this->endedAt !== null;
    }

    /**
     * Whether the call was stopped.
     *
     * @return bool
     */
    public function isCancelled(): bool
    {
        return $this->cancelledAt !== null;
    }
}
