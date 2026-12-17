<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\OwnerConsents;

use DDD\Domain\AI\Entities\MCPPackages\MCPToolRequiresOwnerConfirmation;

/** Three tool methods whose attributes the executor reads for the owner's order (never run). */
class OwnerOrderProbeTools
{
    #[MCPToolRequiresOwnerConfirmation]
    public function approveSomething(): void
    {
    }

    #[MCPToolRequiresOwnerConfirmation(orderInMessageConsents: false)]
    public function payOutSomething(): void
    {
    }

    public function unmarkedWrite(): void
    {
    }
}
