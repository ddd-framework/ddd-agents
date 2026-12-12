<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Rights;

use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\Common\Entities\Accounts\Account;

/** An application's rights service in which exactly the listed accounts read every row (support), no other admin. */
class AgentAccountRightsServiceWithChosenReadersOfAllRowsDouble extends AgentAccountRightsService
{
    /** @var int[] The accounts that read every row */
    public array $readerOfAllRowsAccountIds = [];

    public function isAccountReaderOfAllAgentRows(Account $account): bool
    {
        return in_array((int)($account->id ?? 0), $this->readerOfAllRowsAccountIds, true);
    }
}
