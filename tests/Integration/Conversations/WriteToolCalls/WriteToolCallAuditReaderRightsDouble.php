<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\WriteToolCalls;

use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\Common\Entities\Accounts\Account;

/** Account rights of a test: the named accounts read the whole write tool-call audit, none reads every agent row. */
class WriteToolCallAuditReaderRightsDouble extends AgentAccountRightsService
{
    /**
     * @param int[] $auditReaderAccountIds
     */
    public function __construct(public array $auditReaderAccountIds)
    {
    }

    public function isAccountReaderOfAllAgentRows(Account $account): bool
    {
        return false;
    }

    public function isAccountReaderOfAllWriteToolCalls(Account $account): bool
    {
        return in_array((int)$account->id, $this->auditReaderAccountIds, true);
    }
}
