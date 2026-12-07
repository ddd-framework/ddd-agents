<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Evals\OutboundRecipients\EvalOutboundRecipientCheck;
use DDD\Domain\AI\Services\Eval\EvalOutboundRecipientsService;
use DDD\Domain\Base\Entities\Entity;

/**
 * The eval outbound guard without configuration or container: the test inboxes, test domains, test numbers and eval
 * accounts are set by the test; the eval-run tree is the conversation's own marker; nothing is logged.
 */
class ConfiguredEvalOutboundRecipientsService extends EvalOutboundRecipientsService
{
    /** @var string[] */
    public array $allowedEmailAddresses = [];

    /** @var string[] */
    public array $allowedEmailDomains = [];

    /** @var string[] */
    public array $allowedPhoneNumbers = [];

    /** @var int[] */
    public array $evalAccountIds = [];

    public function isConversationOfAnEvalRunTree(AIConversation $conversation): bool
    {
        return (isset($conversation->runSettings) ? $conversation->runSettings->evalRun : null) === true;
    }

    protected function findAllowedEmailAddresses(): array
    {
        return $this->allowedEmailAddresses;
    }

    protected function findAllowedEmailDomains(): array
    {
        return $this->allowedEmailDomains;
    }

    protected function findAllowedPhoneNumbers(): array
    {
        return $this->allowedPhoneNumbers;
    }

    protected function findConfiguredEvalAccountIds(): array
    {
        return $this->evalAccountIds;
    }

    protected function findAuthAccountId(): ?int
    {
        return null;
    }

    protected function recordIfBlocked(EvalOutboundRecipientCheck $evalOutboundRecipientCheck, ?int $accountId, ?Entity $scope): EvalOutboundRecipientCheck
    {
        return $evalOutboundRecipientCheck;
    }
}
