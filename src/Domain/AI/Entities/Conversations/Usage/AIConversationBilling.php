<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Usage;

use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Domain\Common\Entities\Accounts\Account;

/**
 * Whom a model call made for a conversation is billed to: the conversation's billing entity and the account whose
 * budget is checked ({@see \DDD\Domain\AI\Services\Conversations\AgentToolResultScreeningService::findBillingOfConversation()}).
 *
 * @phpstan-consistent-constructor
 */
class AIConversationBilling extends ValueObject
{
    /** @var Entity|null The billing entity of the conversation; null when it has none */
    public ?Entity $billingEntity = null;

    /** @var Account|null The account whose budget is checked; null when the conversation has none */
    public ?Account $budgetAccount = null;

    /**
     * The billing of one conversation.
     *
     * @param Entity|null $billingEntity
     * @param Account|null $budgetAccount
     * @return static
     */
    public static function create(?Entity $billingEntity, ?Account $budgetAccount): static
    {
        $aIConversationBilling = new static();
        $aIConversationBilling->billingEntity = $billingEntity;
        $aIConversationBilling->budgetAccount = $budgetAccount;
        return $aIConversationBilling;
    }
}
