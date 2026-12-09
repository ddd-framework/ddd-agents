<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * One round (turn) of a conversation as the tabs' round filter needs it: its number, the request row, when it started
 * and the tool-call rows it holds ({@see \DDD\Domain\AI\Services\Conversations\Trace\AgentConversationTraceService::buildRounds()}).
 *
 * @phpstan-consistent-constructor
 */
class AgentConversationRound extends ValueObject
{
    public int $turnNumber = 0;

    public ?int $initiatorMessageId = null;

    public ?DateTime $startedAt = null;

    /** @var int[] The tool-call rows of the round */
    public array $toolCallMessageIds = [];

    /** @var bool Whether this is the running round of a live conversation */
    public bool $isRunning = false;
}
