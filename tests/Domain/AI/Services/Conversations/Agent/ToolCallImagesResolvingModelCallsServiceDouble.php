<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentModelInput;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationModelCallsService;

/** The model calls service with its picture resolution reachable from a test. */
class ToolCallImagesResolvingModelCallsServiceDouble extends AIConversationModelCallsService
{
    public function resolveToolCallImagesOfCall(AIConversation $conversation, AgentModelInput $agentModelInput, ?AIModel $resolvedModel): void
    {
        $this->resolveToolCallImages($conversation, $agentModelInput, $resolvedModel);
    }
}
