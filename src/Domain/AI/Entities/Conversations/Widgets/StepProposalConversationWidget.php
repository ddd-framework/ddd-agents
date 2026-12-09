<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * The base of every PROPOSAL widget: one outward step a tool was asked to take, shown exactly as it will run (a typed
 * preview: an event, a contact change), bound to the stored step that runs it. Written by the consent step only, never
 * by the model ({@see IS_WRITTEN_BY_TOOLS_ONLY}):
 * - attended: the tool hands its proposal to the consent request
 *   ({@see \DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest::withStepProposalWidget()});
 *   the step-confirmation service stores the step and writes THIS widget instead of the generic
 *   {@see OwnerStepConfirmationConversationWidget}, bound to the stored step and its hash ({@see bindToStep()}). The
 *   owner's "Run" and "Discard" go through the same port (`executeStepConfirmation` / `discardStepConfirmation`): no
 *   chat message, the hash check and the "changed meanwhile" notice included;
 * - unattended: the approval request the gate opened carries the exact step; the widget is bound to it
 *   ({@see bindToApprovalRequest()}) and shows that it waits for a person's approval, without buttons.
 *
 * The block is data-complete (the preview the owner confirms is in the block); the STATE (open, running, done, failed,
 * discarded, expired) is read live from the stored step. A subclass declares its `WIDGET_TYPE`, its `CHANGE_KINDS` and
 * its preview fields ({@see getProposalFields()}); everything else is here.
 */
abstract class StepProposalConversationWidget extends ConversationWidget implements OwnerStepBoundConversationWidget
{
    public const string OWNER_CONTROL = 'buttons (run, discard)';

    public const bool IS_WRITTEN_BY_TOOLS_ONLY = true;

    /** @var string[] The kinds of change the subclass proposes (e.g. CREATE, UPDATE, CANCEL); empty = any */
    public const array CHANGE_KINDS = [];

    /** @var int|null The stored step the buttons run or discard (attended); null while unbound or for an approval */
    public ?int $stepConfirmationId = null;

    /** @var string|null The hash of the stored step the widget was written for: a step that hashes otherwise "changed meanwhile" */
    public ?string $contentHash = null;

    /** @var int|null The approval request that carries the step (unattended): the widget shows it waits, no buttons */
    public ?int $approvalRequestId = null;

    /** @var string|null The kind of change, one of {@see CHANGE_KINDS} (the label of the run button follows it) */
    public ?string $changeKind = null;

    /** @var string|null When the preview's data was read (ISO 8601 with offset): the "as of" line of a snapshot */
    public ?string $readAt = null;

    /**
     * @var array|null A step on the connection owner's explicit request (since the permissions release):
     *     `{ownerAccountId, ownerLabel?, placeLabel?}`. The component shows the proposal to that owner only ("once
     *     through your account") and the waiting line to everybody else. Null for every other step.
     */
    public ?array $onOwnerRequest = null;

    /** Marks the proposal as a step on the connection owner's explicit request (shown to that owner only). */
    public function markOnOwnerRequest(int $ownerAccountId, ?string $ownerLabel, ?string $placeLabel): static
    {
        $this->onOwnerRequest = static::withoutNullWidgetFields(['ownerAccountId' => $ownerAccountId, 'ownerLabel' => $ownerLabel, 'placeLabel' => $placeLabel]);
        return $this;
    }

    /** Binds the proposal to the stored step that runs it (the step-confirmation service, attended). */
    public function bindToStep(int $stepConfirmationId, string $contentHash): static
    {
        $this->stepConfirmationId = $stepConfirmationId;
        $this->contentHash = $contentHash;
        $this->approvalRequestId = null;
        return $this;
    }

    /** Binds the proposal to the approval request that carries the step (the connection gate, unattended). */
    public function bindToApprovalRequest(int $approvalRequestId, string $contentHash): static
    {
        $this->approvalRequestId = $approvalRequestId;
        $this->contentHash = $contentHash;
        $this->stepConfirmationId = null;
        return $this;
    }

    /** Stamps when the preview's data was read. */
    public function stampReadAt(?DateTime $readAt = null): static
    {
        $this->readAt = ($readAt ?? new DateTime())->format(DateTime::ATOM);
        return $this;
    }

    /** Whether the proposal is bound to a stored step or an approval request (an unbound proposal is never written). */
    public function isBound(): bool
    {
        return ($this->stepConfirmationId !== null && $this->contentHash !== null) || $this->approvalRequestId !== null;
    }

    /**
     * The stored step of the Run and Discard buttons: set only while the proposal is bound to a stored step (attended);
     * null for an approval request or an unbound proposal. A subclass whose block shows the buttons only in some states
     * narrows it ({@see MailDraftPreviewConversationWidget}: DRAFT only).
     */
    public function findOwnerStepConfirmationId(): ?int
    {
        if ($this->stepConfirmationId === null || $this->stepConfirmationId < 1 || $this->contentHash === null || trim($this->contentHash) === '') {
            return null;
        }
        return $this->stepConfirmationId;
    }

    public function findOwnerStepContentHash(): ?string
    {
        return $this->findOwnerStepConfirmationId() !== null ? trim((string)$this->contentHash) : null;
    }

    /** Whether the kind is one the subclass proposes (any kind when it declares none). */
    public function hasKnownChangeKind(): bool
    {
        return static::CHANGE_KINDS === [] || in_array($this->changeKind, static::CHANGE_KINDS, true);
    }

    /**
     * The proposal's own preview fields, flat next to the binding fields, in block order; null fields are left out.
     *
     * @return array<string, mixed>
     */
    abstract protected function getProposalFields(): array;

    /** The binding fields first, then the kind, the preview fields and the "as of" time. */
    protected function getWidgetFields(): array
    {
        return static::withoutNullWidgetFields(array_merge(
            [
                'stepConfirmationId' => $this->stepConfirmationId,
                'contentHash' => $this->contentHash,
                'approvalRequestId' => $this->approvalRequestId,
                'changeKind' => $this->changeKind,
            ],
            $this->getProposalFields(),
            ['readAt' => $this->readAt, 'onOwnerRequest' => $this->onOwnerRequest]
        ));
    }
}
