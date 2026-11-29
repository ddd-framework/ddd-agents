<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Agent\Context\CompactionThresholdBreakdown;
use DDD\Domain\AI\Entities\Conversations\Agent\Context\ModelCallComposition;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * What the model call that produced a message was made of: the segments of the system content, of the tool schemas
 * and of the message rows, each with its label and its tokens, and the compaction threshold of the conversation.
 */
class AgentMessageContextComposition extends ValueObject
{
    /** @var int|null The message */
    public ?int $messageId = null;

    /** @var int|null The position of the message (`indexInConversation`) */
    public ?int $messageIndex = null;

    /** @var ModelCallComposition|null The segments of the call */
    public ?ModelCallComposition $composition = null;

    /** @var CompactionThresholdBreakdown|null Which compaction threshold applies to the conversation and why */
    public ?CompactionThresholdBreakdown $compactionThreshold = null;

    /**
     * @var bool Whether the composition was rebuilt from today's prompt, skills and space state (it may differ from
     *     what was sent) and not read from a stored payload
     */
    public bool $isReconstructed = true;
}
