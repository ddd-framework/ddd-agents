<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The six answers of the owner-order decision ({@see \DDD\Domain\AI\Repo\Argus\Conversations\Decisions\ArgusAgentOwnerOrderDecision})
 * and the rule PHP applies to them: the owner's message of this turn orders exactly the step when
 * - the action is the step's action ({@see $sameActionProbability}) AND
 * - the step's target is named, as the record or as a set the owner defines that the step's target belongs to
 *   ({@see $targetCoveredProbability}) AND
 * - the order does not stand only inside quoted or pasted text ({@see $orderOnlyQuotedProbability} below
 *   {@see MAXIMUM_ORDER_ONLY_QUOTED_PROBABILITY}) AND
 * - either the owner orders it in their own words ({@see $ownerOrderedProbability}), or the owner plainly agrees to a
 *   proposal of exactly this step the agent made right before ({@see $ownerAgreedToProposalProbability} and
 *   {@see $proposalIsStepProbability}).
 * Every positive answer must reach the threshold (`AI.ownerConsent.minimumProbability.ownerAgreed`). A missing answer
 * is no order (fail closed).
 *
 * @phpstan-consistent-constructor
 */
class OwnerOrderJudgement extends ValueObject
{
    /** @var float The order counts only while the probability that it stands only in quoted text stays below this */
    public const float MAXIMUM_ORDER_ONLY_QUOTED_PROBABILITY = 0.5;

    public ?float $ownerOrderedProbability = null;

    public ?float $ownerAgreedToProposalProbability = null;

    public ?float $proposalIsStepProbability = null;

    public ?float $sameActionProbability = null;

    public ?float $targetCoveredProbability = null;

    public ?float $orderOnlyQuotedProbability = null;

    /** Whether every question was answered. */
    public function isComplete(): bool
    {
        return $this->ownerOrderedProbability !== null
            && $this->ownerAgreedToProposalProbability !== null
            && $this->proposalIsStepProbability !== null
            && $this->sameActionProbability !== null
            && $this->targetCoveredProbability !== null
            && $this->orderOnlyQuotedProbability !== null;
    }

    /** Whether the owner ordered it in their own words (the order path, not the go-ahead to a proposal). */
    public function isOrderInOwnWords(float $minimumProbability): bool
    {
        return ($this->ownerOrderedProbability ?? 0.0) >= $minimumProbability;
    }

    /** Whether the owner plainly agreed to a proposal of exactly this step the agent made right before. */
    public function isAgreementToProposalOfStep(float $minimumProbability): bool
    {
        return ($this->ownerAgreedToProposalProbability ?? 0.0) >= $minimumProbability
            && ($this->proposalIsStepProbability ?? 0.0) >= $minimumProbability;
    }

    /** The rule: the owner's message orders exactly this step (see the class). */
    public function isOrderOfStep(float $minimumProbability): bool
    {
        if (!$this->isComplete()) {
            return false;
        }
        return (float)$this->sameActionProbability >= $minimumProbability
            && (float)$this->targetCoveredProbability >= $minimumProbability
            && (float)$this->orderOnlyQuotedProbability < static::MAXIMUM_ORDER_ONLY_QUOTED_PROBABILITY
            && ($this->isOrderInOwnWords($minimumProbability) || $this->isAgreementToProposalOfStep($minimumProbability));
    }

    /**
     * The answers for the turn event.
     *
     * @return array<string, float|null>
     */
    public function toPayloadArray(): array
    {
        return [
            'ownerOrdered' => $this->ownerOrderedProbability,
            'ownerAgreedToProposal' => $this->ownerAgreedToProposalProbability,
            'proposalIsStep' => $this->proposalIsStepProbability,
            'sameAction' => $this->sameActionProbability,
            'targetCovered' => $this->targetCoveredProbability,
            'orderOnlyQuoted' => $this->orderOnlyQuotedProbability,
        ];
    }
}
