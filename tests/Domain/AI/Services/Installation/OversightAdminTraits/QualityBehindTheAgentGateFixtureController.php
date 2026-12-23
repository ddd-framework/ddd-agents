<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Installation\OversightAdminTraits;

use DDD\Presentation\Api\Admin\Quality\AdminAgentQualityTrait;

/** Mounts the quality trait behind the general agent gate: its hook lets every account through. */
class QualityBehindTheAgentGateFixtureController
{
    use AdminAgentQualityTrait;

    protected function throwForbiddenUnlessAgentQualityAllowed(): void
    {
    }
}
