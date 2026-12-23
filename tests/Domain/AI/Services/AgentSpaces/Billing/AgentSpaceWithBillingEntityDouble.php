<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\AgentSpaces\Billing;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\Base\Entities\Entity;

/**
 * A space of an application that names a billing entity of the test's choice (null = none, like a personal or team
 * space of the package).
 */
class AgentSpaceWithBillingEntityDouble extends AgentSpace
{
    public ?Entity $billingEntityOfTest = null;

    public function findBillingEntity(): ?Entity
    {
        return $this->billingEntityOfTest;
    }
}
