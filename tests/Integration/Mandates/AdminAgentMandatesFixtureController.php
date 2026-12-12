<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Mandates;

use DDD\Presentation\Api\Admin\Mandates\AdminAgentMandatesTrait;

/** An application's mandates controller that lets every signed-in account use the agent (own mandates only). */
class AdminAgentMandatesFixtureController
{
    use AdminAgentMandatesTrait;

    protected function throwForbiddenUnlessAgentMandatesAllowed(): void
    {
    }
}
