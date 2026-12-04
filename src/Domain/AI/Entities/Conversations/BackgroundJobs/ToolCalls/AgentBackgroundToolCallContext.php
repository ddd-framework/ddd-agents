<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\BackgroundJobs\ToolCalls;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * What the worker loads to run a background tool call
 * ({@see \DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls\AgentToolCallBackgroundJobsService::loadCallMessageAndConversation()}):
 * the row of the call and its conversation with the context tail and the space relations.
 *
 * @phpstan-consistent-constructor
 */
class AgentBackgroundToolCallContext extends ValueObject
{
    /** @var AIConversationMessage The row that carries the call */
    public AIConversationMessage $callMessage;

    /** @var AIConversation The conversation of the call */
    public AIConversation $conversation;

    /**
     * The context of one call.
     *
     * @param AIConversationMessage $callMessage
     * @param AIConversation $conversation
     * @return static
     */
    public static function create(AIConversationMessage $callMessage, AIConversation $conversation): static
    {
        $agentBackgroundToolCallContext = new static();
        $agentBackgroundToolCallContext->callMessage = $callMessage;
        $agentBackgroundToolCallContext->conversation = $conversation;
        return $agentBackgroundToolCallContext;
    }
}
