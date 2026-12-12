<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\AgentSpaces\Anchors;

use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationAgentSpacesTrait;
use DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationBackgroundJobsTrait;
use DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationModelChangeTrait;
use DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationReadsTrait;
use DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationStepConfirmationsTrait;
use DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationTraceTrait;
use DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationWritesTrait;
use DDD\Presentation\Api\Agents\Conversations\Controller\AgentSelectableModelsTrait;

/** A consuming application's chat controller that mounts every conversation write route and lets every caller pick the model. */
class SharedConversationWritesFixtureController
{
    use AgentConversationReadsTrait, AgentConversationWritesTrait, AgentConversationTraceTrait, AgentConversationBackgroundJobsTrait,
        AgentConversationModelChangeTrait, AgentConversationStepConfirmationsTrait, AgentConversationAgentSpacesTrait, AgentSelectableModelsTrait;

    protected function throwForbiddenUnlessConversationModelChangeAllowed(): void
    {
    }

    public function callFindVisibleConversation(AIConversationsService $aIConversationsService, int $aiConversationId): AIConversation
    {
        return $this->findVisibleConversation($aIConversationsService, $aiConversationId);
    }
}
