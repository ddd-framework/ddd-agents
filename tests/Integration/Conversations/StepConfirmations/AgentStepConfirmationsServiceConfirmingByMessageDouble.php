<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\StepConfirmations;

use DDD\Domain\AI\Entities\Conversations\AIConversation;

/**
 * The step service with scripted runs whose conversation is open to the owner's typed agreement or not, as the test
 * says (the default hook reads the conversation's origin, the phone line and the chat threads of connections).
 */
class AgentStepConfirmationsServiceConfirmingByMessageDouble extends AgentStepConfirmationsServiceWithScriptedRunsDouble
{
    public bool $isOpenToTypedAgreement = true;

    protected function isConversationOpenToTypedAgreement(AIConversation $conversation): bool
    {
        return $this->isOpenToTypedAgreement;
    }
}
