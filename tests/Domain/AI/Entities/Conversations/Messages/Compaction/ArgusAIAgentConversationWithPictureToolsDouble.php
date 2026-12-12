<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Messages\Compaction;

use DDD\Domain\AI\Repo\Argus\Conversations\ArgusAIAgentConversation;

/** The egress conversation with the picture tool installed: `generateImages` is compacted after its turn. */
class ArgusAIAgentConversationWithPictureToolsDouble extends ArgusAIAgentConversation
{
    protected function isToolCompactedAfterTurn(string $toolName): bool
    {
        return $toolName === 'generateImages';
    }
}
