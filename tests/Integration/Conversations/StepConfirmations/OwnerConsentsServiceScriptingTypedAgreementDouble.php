<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\StepConfirmations;

use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentDecisionResult;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentVerdict;
use DDD\Domain\AI\Entities\Conversations\AIConversation;

/**
 * The consent service with the decision of a typed agreement scripted: the decision model "answers" the scripted
 * owner-agreed probability over the dialogue the live code builds; every asked dialogue is recorded.
 */
class OwnerConsentsServiceScriptingTypedAgreementDouble extends OwnerConsentsServiceHoldingStepsDouble
{
    public float $ownerAgreedProbability = 0.97;

    /** @var string[] The speakers and indexes of every dialogue the decision was asked over (`WIDGET@2 ASSISTANT@3 OWNER@4`) */
    public array $askedDialogues = [];

    protected function decideTypedAgreement(
        AIConversation $conversation,
        OwnerConsentRequest $request,
        int $stepMessageIndex,
        int $ownerMessageIndex
    ): OwnerConsentDecisionResult {
        $dialogue = $this->buildTypedAgreementDialogue($conversation->messages, $request, $stepMessageIndex, $ownerMessageIndex, null);
        $dialogueSpeakers = [];
        foreach ($dialogue->getElements() as $dialogueLine) {
            $dialogueSpeakers[] = $dialogueLine->speaker . '@' . $dialogueLine->messageIndex;
        }
        $this->askedDialogues[] = implode(' ', $dialogueSpeakers);
        return OwnerConsentDecisionResult::create(
            OwnerConsentVerdict::decided($request, 0.0, $this->ownerAgreedProbability, $ownerMessageIndex, OwnerConsentVerdict::DECIDED_BY_DECISION_MODEL),
            $dialogue
        );
    }
}
