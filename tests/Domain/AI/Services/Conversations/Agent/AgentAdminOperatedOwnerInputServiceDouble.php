<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\AdminOperatedOwnerMessages;
use DDD\Domain\AI\Services\Conversations\Agent\AgentAdminOperatedOwnerInputService;
use DDD\Domain\Common\Entities\Accounts\Account;

/** The stamp service with a request switch, admins by account id and an in-memory map in place of the shared cache. */
class AgentAdminOperatedOwnerInputServiceDouble extends AgentAdminOperatedOwnerInputService
{
    public bool $handlesHttpRequest = true;

    /** @var int[] the account ids that count as verified admins */
    public array $verifiedAdminAccountIds = [];

    /** @var array<int, array<array-key, mixed>> the shared cache: conversation id => its stored map of stamps */
    public array $cachedStampsByConversationId = [];

    protected function isHandlingAnHttpRequest(): bool
    {
        return $this->handlesHttpRequest;
    }

    protected function isAdminAccountVerified(Account $account): bool
    {
        return in_array((int)($account->id ?? 0), $this->verifiedAdminAccountIds, true);
    }

    protected function readStampsFromCache(int $conversationId): AdminOperatedOwnerMessages
    {
        return AdminOperatedOwnerMessages::fromRepositoryMap($this->cachedStampsByConversationId[$conversationId] ?? []);
    }

    protected function writeStampsToCache(int $conversationId, AdminOperatedOwnerMessages $adminOperatedOwnerMessages): void
    {
        if ($adminOperatedOwnerMessages->count() === 0) {
            unset($this->cachedStampsByConversationId[$conversationId]);
            return;
        }
        $this->cachedStampsByConversationId[$conversationId] = json_decode((string)json_encode($adminOperatedOwnerMessages->toRepositoryObject()), true);
    }
}
