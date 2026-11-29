<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The narrated line of a tool-call message, read from an `activityLine` turn event.
 */
class AgentTraceActivityLine extends ValueObject
{
    /** @var string[] The states of a line whose call has ended */
    public const array ENDED_STATES = ['finished', 'failed', 'skipped'];

    /** @var int The tool-call message the line narrates */
    public int $toolCallMessageId = 0;

    /** @var string The line */
    public string $line = '';

    /** @var string The state of the call the line tells */
    public string $state = '';

    /** @return bool Whether the line tells a call that has ended */
    public function isEndedState(): bool
    {
        return in_array($this->state, self::ENDED_STATES, true);
    }

    /**
     * @param int $toolCallMessageId
     * @return string
     */
    public static function buildUniqueKeyOfMessageId(int $toolCallMessageId): string
    {
        return static::uniqueKeyStatic('message' . $toolCallMessageId);
    }

    /** @return string The tool-call message: one line per message */
    public function uniqueKey(): string
    {
        return static::buildUniqueKeyOfMessageId($this->toolCallMessageId);
    }
}
