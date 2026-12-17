<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What {@see \DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService::reserveOwnerConsentForStep()} gave
 * the tool for its write: UNGATED — no owner consent applies (an HTTP MCP or harness call), write;
 * RESERVED — this call holds the owner's consent, write, then mark it used or release it; COVERED_BY_MANDATE — a standing
 * mandate covers the step, write (nothing to mark or release); NOT_RESERVED — no consent this
 * call may use: write nothing and answer {@see buildModelFacingText()}.
 *
 * @phpstan-consistent-constructor
 */
class OwnerConsentReservation extends ValueObject
{
    public const string OUTCOME_UNGATED = 'UNGATED';
    public const string OUTCOME_RESERVED = 'RESERVED';
    public const string OUTCOME_NOT_RESERVED = 'NOT_RESERVED';
    public const string OUTCOME_COVERED_BY_MANDATE = 'COVERED_BY_MANDATE';

    public string $outcome = self::OUTCOME_NOT_RESERVED;

    /** The verdict the reservation was decided on. */
    public OwnerConsentVerdict $verdict;

    /** The step, its target and its consequence. */
    public OwnerConsentRequest $request;

    /** The reserved record, set for RESERVED only. */
    public ?OwnerConsentUse $reservedUse = null;

    public static function ungated(OwnerConsentRequest $request, OwnerConsentVerdict $verdict): self
    {
        return self::withOutcome(self::OUTCOME_UNGATED, $request, $verdict);
    }

    public static function reserved(OwnerConsentRequest $request, OwnerConsentVerdict $verdict, OwnerConsentUse $reservedUse): self
    {
        $ownerConsentReservation = self::withOutcome(self::OUTCOME_RESERVED, $request, $verdict);
        $ownerConsentReservation->reservedUse = $reservedUse;
        return $ownerConsentReservation;
    }

    public static function coveredByMandate(OwnerConsentRequest $request, OwnerConsentVerdict $verdict): self
    {
        return self::withOutcome(self::OUTCOME_COVERED_BY_MANDATE, $request, $verdict);
    }

    public static function notReserved(OwnerConsentRequest $request, OwnerConsentVerdict $verdict): self
    {
        return self::withOutcome(self::OUTCOME_NOT_RESERVED, $request, $verdict);
    }

    protected static function withOutcome(string $outcome, OwnerConsentRequest $request, OwnerConsentVerdict $verdict): static
    {
        $ownerConsentReservation = new static();
        $ownerConsentReservation->outcome = $outcome;
        $ownerConsentReservation->request = $request;
        $ownerConsentReservation->verdict = $verdict;
        return $ownerConsentReservation;
    }

    public function isWriteAllowed(): bool
    {
        return $this->outcome !== self::OUTCOME_NOT_RESERVED;
    }

    /**
     * Whether this call holds the owner's ORDER of this turn ({@see OwnerConsentVerdict::CONSENT_SOURCE_ORDERED_IN_THIS_TURN}):
     * the step runs without a card, and the agent reports afterwards what it did, with the records.
     */
    public function isConsentedByOwnerOrder(): bool
    {
        return $this->outcome === self::OUTCOME_RESERVED && $this->verdict->isConsentedByOwnerOrder();
    }

    /**
     * Whether the step is refused for this run without a question to the owner: a standing mandate's host refused it
     * ({@see OwnerConsentVerdict::FAILURE_REFUSED_UNDER_MANDATE}) or the approved order of a schedule does not cover it
     * ({@see OwnerConsentVerdict::FAILURE_NOT_COVERED_BY_ORDER}). Nothing waits for the owner; calling again changes nothing.
     */
    public function isRefusedWithoutOwnerQuestion(): bool
    {
        return !$this->isWriteAllowed() && in_array(
            $this->verdict->failure,
            [OwnerConsentVerdict::FAILURE_REFUSED_UNDER_MANDATE, OwnerConsentVerdict::FAILURE_NOT_COVERED_BY_ORDER],
            true
        );
    }

    /**
     * Whether the step was stored and waits for the owner's click on its widget: the widget is the question, so a tool
     * adds no question of its own to {@see buildModelFacingText()} (a "Shall I …?" beside the button asks twice).
     */
    public function isAwaitingOwnerClick(): bool
    {
        return !$this->isWriteAllowed() && $this->verdict->failure === OwnerConsentVerdict::FAILURE_AWAITING_OWNER_CLICK;
    }

    /**
     * The text the model reads when the tool wrote nothing: the verdict's text, or — when the owner did agree but
     * another call of this tool already used that agreement — the same "ask the owner" text, since this call needs an
     * agreement of its own. '' when the write is allowed.
     */
    public function buildModelFacingText(): string
    {
        if ($this->isWriteAllowed()) {
            return '';
        }
        if (!$this->verdict->consented) {
            return $this->verdict->buildModelFacingText($this->request);
        }
        return 'NOT DONE — nothing was changed. The owner\'s confirmation was already used by another call of this tool; '
            . 'this step needs a confirmation of its own. Ask the owner explicitly about exactly this step — '
            . $this->request->targetLine . ' — and tell them the consequence: ' . $this->request->consequenceLine
            . '. Call this tool again with the SAME arguments only AFTER the owner confirmed.';
    }
}
