<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Services\Conversations\Agent\AgentAdminOperatedOwnerInputService;
use DDD\Domain\Common\Entities\Accounts\Account;

/** The stamp service with a request switch, admins by account id and an in-memory map in place of the shared cache. */
class AgentAdminOperatedOwnerInputServiceDouble extends AgentAdminOperatedOwnerInputService
{
    public bool $handlesHttpRequest = true;

    /** @var int[] the account ids that count as verified admins */
    public array $verifiedAdminAccountIds = [];

    /** @var array<int, array<int, array{messageId: int, adminAccountId: int}>> the shared cache: conversation id => its stamps */
    public array $cachedStampsByConversationId = [];

    protected function isHandlingAnHttpRequest(): bool
    {
        return $this->handlesHttpRequest;
    }

    protected function isAdminAccountVerified(Account $account): bool
    {
        return in_array((int)($account->id ?? 0), $this->verifiedAdminAccountIds, true);
    }

    protected function readStampsFromCache(int $conversationId): array
    {
        return $this->cachedStampsByConversationId[$conversationId] ?? [];
    }

    protected function writeStampsToCache(int $conversationId, array $stamps): void
    {
        if ($stamps === []) {
            unset($this->cachedStampsByConversationId[$conversationId]);
            return;
        }
        $this->cachedStampsByConversationId[$conversationId] = $stamps;
    }
}
