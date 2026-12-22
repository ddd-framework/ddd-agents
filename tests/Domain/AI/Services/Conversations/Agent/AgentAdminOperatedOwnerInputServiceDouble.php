<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\Agent\AgentAdminOperatedOwnerInputService;
use DDD\Domain\Common\Entities\Accounts\Account;

/** The stamp service with a request switch, admins by account id and a recorded slice write instead of the database. */
class AgentAdminOperatedOwnerInputServiceDouble extends AgentAdminOperatedOwnerInputService
{
    public bool $handlesHttpRequest = true;

    /** @var int[] the account ids that count as verified admins */
    public array $verifiedAdminAccountIds = [];

    /** @var int[] the ids of the conversations whose slice was written */
    public array $persistedConversationIds = [];

    protected function isHandlingAnHttpRequest(): bool
    {
        return $this->handlesHttpRequest;
    }

    protected function isAdminAccountVerified(Account $account): bool
    {
        return in_array((int)($account->id ?? 0), $this->verifiedAdminAccountIds, true);
    }

    protected function persistAdminOperatedOwnerMessagesSlice(AIConversation $conversation): void
    {
        $this->persistedConversationIds[] = (int)$conversation->id;
    }
}
