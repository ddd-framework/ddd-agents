<?php

declare(strict_types=1);

/**
 * The thresholds of the owner-consent check — read as `Config::get('AI.ownerConsent')`
 * ({@see \DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentSettings}). An application
 * replaces this file whole with its own `config/app/AI/ownerConsent.php`; a missing or invalid key keeps its default.
 *
 * `minimumProbability.stepExplained`: the decision model's probability that the agent explained the step (its target
 * and its consequence) must reach this. `minimumProbability.ownerAgreed`: its probability that the owner agreed to
 * that step must reach this. A step is consented only when both do. Default 0.90 each: above every trap and below
 * every genuine consent of the recorded dialogues it was set on. Raising a value refuses more genuine yeses; lowering
 * it lets more traps through — measure on the host's own dialogues before changing it.
 *
 * `stepConfirmation.byButtonInChat`: in an attended chat a step that needs the owner's confirmation is stored as it was
 * asked and shown with a run button (widget `OwnerStepConfirmation`); the click runs exactly that step. The decision
 * model then decides only on the phone. Default false. `stepConfirmation.openHours`: how long a stored step waits for
 * the click (default 24).
 *
 * `stepConfirmation.typedAgreementAlsoConfirms`: with the run button on, the owner's own typed agreement in the chat
 * ALSO confirms the stored step. When the owner's next message arrives while exactly one step of the conversation waits
 * for its click, the platform (never the chat model) asks the owner-consent decision whether that message agrees to that
 * step (`minimumProbability.ownerAgreed`; the card counts as the explanation); above it the stored step runs exactly as a
 * click would and its card shows it as confirmed in the chat. A question, a conditional yes, a yes to something else or
 * two waiting steps run nothing. Needs `byButtonInChat` true and the decision site `ownerConsent` `on`. Residual risk: a
 * "yes" the owner meant for a different question the agent asked right under the card may be judged as agreement and run
 * the card's step. Default false.
 *
 * `ownerOrderConsents`: the owner's word is the consent. When the owner's own typed message that started THIS turn
 * orders exactly the step a gated tool is about to take — the action and its target (records, or a set the owner
 * defines: "all open tickets about rejected rides") — or plainly agrees to the agent's proposal of exactly this step in
 * its text right before ("ja, mach das so"), the step runs in this turn without a card and without a second yes. The
 * platform decides it (the owner-order decision, six single-judgment questions, `minimumProbability.ownerAgreed`), never
 * the chat model. Never for: a step the agent proposes itself without the owner's go-ahead, a call on other records or
 * another action than ordered, a run without the owner (schedules, background, delegations, channels without the
 * owner, the phone), a click-only step, an order that stands only in quoted or pasted text, a platform-written,
 * voice-transcribed or filtered owner row, a tool declaring `MCPToolRequiresOwnerConfirmation(orderInMessageConsents:
 * false)`. The agent then says what it did, with the records, so the owner can take it back. Default true.
 */
return [
    'ownerOrderConsents' => true,
    'minimumProbability' => [
        'stepExplained' => 0.90,
        'ownerAgreed' => 0.90,
    ],
    'stepConfirmation' => [
        'byButtonInChat' => false,
        'typedAgreementAlsoConfirms' => false,
        'openHours' => 24,
    ],
];
