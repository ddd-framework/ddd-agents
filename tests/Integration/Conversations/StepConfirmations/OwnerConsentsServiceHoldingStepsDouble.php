<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\StepConfirmations;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentVerdict;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService;

/** The consent service's hold for the owner's click, with the button switched on and reachable from a test */
class OwnerConsentsServiceHoldingStepsDouble extends OwnerConsentsService
{
    public function holdStep(AgentToolCallProvenance $callProvenance, AIConversation $conversation, OwnerConsentRequest $request): ?OwnerConsentVerdict
    {
        return $this->holdStepForOwnerClick($callProvenance, $conversation, $request, new AIConversationMessages());
    }

    /** The hold with the rows the turn loaded (the owner turn's start and the calls of the turn) */
    public function holdStepWithRows(AgentToolCallProvenance $callProvenance, AIConversation $conversation, OwnerConsentRequest $request, AIConversationMessages $messages): ?OwnerConsentVerdict
    {
        return $this->holdStepForOwnerClick($callProvenance, $conversation, $request, $messages);
    }

    protected function isStepConfirmedByButton(AgentToolCallProvenance $callProvenance, AIConversation $conversation, AIConversationMessages $messages): bool
    {
        return true;
    }
}
