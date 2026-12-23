<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\AgentSpaces\Billing;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\Common\Entities\Accounts\Account;

/** A billing entity of an application that names its own account (`getAccount()`), as a location of a business does. */
class BillingEntityWithAccountDouble extends AgentSpace
{
    public ?Account $accountOfTest = null;

    public function getAccount(): ?Account
    {
        return $this->accountOfTest;
    }
}
