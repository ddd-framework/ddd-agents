<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Installation\OversightAdminTraits;

use DDD\Presentation\Api\Admin\Quality\AdminAgentEvalsTrait;
use RuntimeException;

/** Mounts the evals trait with a hook that needs what only a request has. */
class EvalsWithAServiceHookFixtureController
{
    use AdminAgentEvalsTrait;

    protected function throwForbiddenUnlessAgentEvalsAllowed(): void
    {
        throw new RuntimeException('no request');
    }
}
