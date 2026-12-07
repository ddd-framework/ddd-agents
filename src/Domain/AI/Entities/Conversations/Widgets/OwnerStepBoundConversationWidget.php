<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

/**
 * A widget whose buttons run or discard ONE stored step (an `AgentStepConfirmation`) through the step-confirmation
 * port (`executeStepConfirmation` with the hash the widget was written for, `discardStepConfirmation`), as the frontend
 * draws it: the generic {@see OwnerStepConfirmationConversationWidget} and every proposal bound to a stored step
 * ({@see StepProposalConversationWidget}: `MailDraftPreview`, `ContactChangeProposal`, `CalendarEventProposal`, and a
 * proposal an application adds). Implemented by a {@see ConversationWidget} subclass restored from its stored block
 * ({@see ConversationWidget::fromWidgetBlock()}).
 *
 * Who reads it: the evaluation's owner click (`[[ownerStep:run]]` / `[[ownerStep:discard]]`,
 * `AgentEvalShownOwnerSteps`) and the simulated owner's transcript, so a new step widget is clickable there without a
 * change to the harness.
 */
interface OwnerStepBoundConversationWidget
{
    /**
     * The stored step the widget's Run and Discard buttons act on, or null when this widget shows no such buttons (a
     * proposal bound to an approval request, an unbound preview, a state without buttons).
     */
    public function findOwnerStepConfirmationId(): ?int;

    /** The hash of the stored step the widget was written for: the Run button sends it back; null without a step. */
    public function findOwnerStepContentHash(): ?string;
}
