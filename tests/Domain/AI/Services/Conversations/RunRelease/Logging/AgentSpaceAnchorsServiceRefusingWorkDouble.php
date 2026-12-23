<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\RunRelease\Logging;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService;

/** The anchors service answering a fixed reason against work in every conversation (a space that is no longer usable). */
class AgentSpaceAnchorsServiceRefusingWorkDouble extends AgentSpaceAnchorsService
{
    public const string REFUSAL_REASON = 'the space was removed';

    public function findReasonAgainstWorkInConversation(AIConversation $aIConversation): ?string
    {
        return self::REFUSAL_REASON;
    }
}
