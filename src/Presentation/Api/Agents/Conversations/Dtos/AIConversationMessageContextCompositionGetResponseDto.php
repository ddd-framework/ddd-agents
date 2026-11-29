<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Domain\AI\Entities\Conversations\Agent\Context\CompactionThresholdBreakdown;
use DDD\Domain\AI\Entities\Conversations\Agent\Context\ModelCallComposition;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * The context composition of one message: the segments of the system content, of the tool schemas and of the message
 * rows (each with its label and its tokens) and the compaction threshold of the conversation.
 */
class AIConversationMessageContextCompositionGetResponseDto extends RestResponseDto
{
    /** @var int The message */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public int $messageId;

    /** @var int|null The position of the message (`indexInConversation`) */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?int $messageIndex = null;

    /** @var ModelCallComposition The segments of the call */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public ModelCallComposition $composition;

    /** @var CompactionThresholdBreakdown Which compaction threshold applies to the conversation and why */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public CompactionThresholdBreakdown $compactionThreshold;

    /** @var bool Whether the composition was rebuilt from today's prompt, skills and space state (it may differ from what was sent) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public bool $isReconstructed = true;
}
