<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Evals;

use DDD\Presentation\Api\Admin\Quality\AdminAgentEvalsTrait;

/** An application's eval-runs controller that lets every signed-in account read, start and stop. */
class AdminAgentEvalsFixtureController
{
    use AdminAgentEvalsTrait;

    protected function throwForbiddenUnlessAgentEvalsAllowed(): void
    {
    }

    protected function throwForbiddenUnlessAgentEvalRunStartAllowed(): void
    {
    }
}
