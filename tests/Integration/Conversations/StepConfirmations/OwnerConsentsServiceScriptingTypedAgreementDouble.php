<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\StepConfirmations;

use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentDecisionResult;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentVerdict;
use DDD\Domain\AI\Entities\Conversations\AIConversation;

/**
 * The consent service with the decision of a typed agreement scripted: the decision model "answers" the scripted
 * owner-agreed probability over the dialogue the live code builds (from the rows it reads, the stored rows before the
 * owner's message included); every asked dialogue is recorded, with the texts of its lines.
 */
class OwnerConsentsServiceScriptingTypedAgreementDouble extends OwnerConsentsServiceHoldingStepsDouble
{
    public float $ownerAgreedProbability = 0.97;

    /** @var string[] The speakers and indexes of every dialogue the decision was asked over (`WIDGET@2 ASSISTANT@3 OWNER@4`) */
    public array $askedDialogues = [];

    /** @var array<int, string[]> The texts of the lines of every asked dialogue, in the order of {@see $askedDialogues} */
    public array $askedDialogueTexts = [];

    protected function decideTypedAgreement(
        AIConversation $conversation,
        OwnerConsentRequest $request,
        int $stepMessageIndex,
        int $ownerMessageIndex
    ): OwnerConsentDecisionResult {
        $dialogueMessages = $this->findTypedAgreementDialogueMessages($conversation, $stepMessageIndex, $ownerMessageIndex);
        $dialogue = $this->buildTypedAgreementDialogue($dialogueMessages ?? $conversation->messages, $request, $stepMessageIndex, $ownerMessageIndex, null);
        $dialogueSpeakers = [];
        foreach ($dialogue->getElements() as $dialogueLine) {
            $dialogueSpeakers[] = $dialogueLine->speaker . '@' . $dialogueLine->messageIndex;
        }
        $this->askedDialogues[] = implode(' ', $dialogueSpeakers);
        $dialogueTexts = [];
        foreach ($dialogue->getElements() as $dialogueLine) {
            $dialogueTexts[] = $dialogueLine->text;
        }
        $this->askedDialogueTexts[] = $dialogueTexts;
        return OwnerConsentDecisionResult::create(
            OwnerConsentVerdict::decided($request, 0.0, $this->ownerAgreedProbability, $ownerMessageIndex, OwnerConsentVerdict::DECIDED_BY_DECISION_MODEL),
            $dialogue
        );
    }
}
