<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Delegation;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The model a sub-agent runs on, as the tier choice decided it
 * ({@see \DDD\Domain\AI\Services\Conversations\Agent\AgentDelegationModelTiersService::chooseModelOfSubAgent()}): the
 * tier asked for, the tier and the model it runs on, and the note the requester reads when the request was not
 * followed (an unmapped tier, a tier above the parent's, a model that cannot run the task).
 *
 * @phpstan-consistent-constructor
 */
class AgentDelegationModelChoice extends ValueObject
{
    /** The tier the request named (or the default tier); null = none. */
    public ?string $requestedTier = null;

    /** The model the child is pinned to; null = it inherits the parent's model. */
    public ?string $pinnedModelName = null;

    /** The model the child runs on (the pinned one, else the parent's); null when the parent's is not known. */
    public ?string $modelName = null;

    /** The tier of {@see $modelName} in the host's mapping; null when the model is mapped to no tier. */
    public ?string $tier = null;

    /** Why the request was not followed, one sentence for the requester; null when it was (or none was made). */
    public ?string $note = null;

    /** The child inherits the parent's model, with a note when a tier was asked for and not followed. */
    public static function onParentModel(?string $requestedTier, ?string $parentModelName, ?string $parentTier, ?string $note): static
    {
        $agentDelegationModelChoice = new static();
        $agentDelegationModelChoice->requestedTier = $requestedTier;
        $agentDelegationModelChoice->modelName = $parentModelName;
        $agentDelegationModelChoice->tier = $parentTier;
        $agentDelegationModelChoice->note = $note;
        return $agentDelegationModelChoice;
    }

    /** The child is pinned to the tier's model. */
    public static function onTierModel(string $tier, string $modelName): static
    {
        $agentDelegationModelChoice = new static();
        $agentDelegationModelChoice->requestedTier = $tier;
        $agentDelegationModelChoice->pinnedModelName = $modelName;
        $agentDelegationModelChoice->modelName = $modelName;
        $agentDelegationModelChoice->tier = $tier;
        return $agentDelegationModelChoice;
    }
}
