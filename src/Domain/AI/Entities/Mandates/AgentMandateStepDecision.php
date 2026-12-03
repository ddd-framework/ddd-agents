<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Mandates;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Traits\Serializer\Attributes\HideProperty;

/**
 * The answer of the schedule gate for one step of an owner-absent run
 * ({@see \DDD\Domain\AI\Services\Mandates\AgentMandatesService::decideScheduleStep()}):
 *
 * - NOT_APPLICABLE: no scheduled run, a turn a person started in the run, or a schedule that is not live — the call
 *   site applies the rules it had before (attended consent, today's unattended rules);
 * - LEGACY: a schedule that is not managed by an approved order — the call site does what it did before the orders
 *   (the account's mandates, `SEND_BY_RULE`);
 * - COVERED: an ACTIVE permission row of the run's order covers the step ({@see $mandateId});
 * - NOT_COVERED: a managed schedule whose order does not cover the step — the call site asks a person
 *   (an approval request) or refuses; it never falls back to the account's mandates.
 */
class AgentMandateStepDecision extends ValueObject
{
    public const string OUTCOME_NOT_APPLICABLE = 'NOT_APPLICABLE';

    public const string OUTCOME_LEGACY = 'LEGACY';

    public const string OUTCOME_COVERED = 'COVERED';

    public const string OUTCOME_NOT_COVERED = 'NOT_COVERED';

    public string $outcome = self::OUTCOME_NOT_APPLICABLE;

    /** @var int|null The permission row that covers the step (COVERED) */
    public ?int $mandateId = null;

    /** @var int|null The order the decision was taken under */
    public ?int $orderMandateId = null;

    /**
     * @var AgentMandate|null The permission row that covers the step (COVERED), as the gate read it: the call site
     * hands it on without reading it again (an eval fixture row has no stored row)
     */
    #[HideProperty]
    public ?AgentMandate $coveringMandate = null;

    /** @var string|null Why (NOT_COVERED, NOT_APPLICABLE), for logs and the refusal text */
    public ?string $reason = null;

    public static function notApplicable(string $reason): static
    {
        return static::withOutcome(self::OUTCOME_NOT_APPLICABLE, $reason);
    }

    public static function legacy(): static
    {
        return static::withOutcome(self::OUTCOME_LEGACY, 'the schedule is not managed by an approved order');
    }

    public static function covered(int $mandateId, ?int $orderMandateId, ?AgentMandate $coveringMandate = null): static
    {
        $decision = static::withOutcome(self::OUTCOME_COVERED, null);
        $decision->mandateId = $mandateId;
        $decision->orderMandateId = $orderMandateId;
        $decision->coveringMandate = $coveringMandate;
        return $decision;
    }

    public static function notCovered(string $reason, ?int $orderMandateId = null): static
    {
        $decision = static::withOutcome(self::OUTCOME_NOT_COVERED, $reason);
        $decision->orderMandateId = $orderMandateId;
        return $decision;
    }

    protected static function withOutcome(string $outcome, ?string $reason): static
    {
        $decision = new static();
        $decision->outcome = $outcome;
        $decision->reason = $reason;
        return $decision;
    }

    public function isCovered(): bool
    {
        return $this->outcome === self::OUTCOME_COVERED;
    }

    public function isNotCovered(): bool
    {
        return $this->outcome === self::OUTCOME_NOT_COVERED;
    }

    /** Whether the call site keeps the rules it had before the orders (NOT_APPLICABLE, LEGACY). */
    public function keepsTheRulesBeforeOrders(): bool
    {
        return $this->outcome === self::OUTCOME_NOT_APPLICABLE || $this->outcome === self::OUTCOME_LEGACY;
    }
}
