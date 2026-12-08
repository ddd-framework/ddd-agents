<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Skills;

use DDD\Domain\AI\Services\Conversations\Agent\AgentConversationModelSwitchesService;
use DDD\Domain\Common\Entities\Accounts\Account;

/** A host whose model switch is allowed to one account only; counts how often the hook is asked. */
class ModelSwitchForOneAccountServiceDouble extends AgentConversationModelSwitchesService
{
    public int $accountIdAllowedToSwitch = 0;

    public int $askedCount = 0;

    public function mayAccountSwitchConversationModel(?Account $account): bool
    {
        $this->askedCount++;
        return $account !== null && $account->id === $this->accountIdAllowedToSwitch;
    }
}
