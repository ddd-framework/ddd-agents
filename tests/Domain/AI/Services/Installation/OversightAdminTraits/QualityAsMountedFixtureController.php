<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Installation\OversightAdminTraits;

use DDD\Presentation\Api\Admin\Quality\AdminAgentQualityTrait;

/** Mounts the quality trait as it is: its hook refuses every account. */
class QualityAsMountedFixtureController
{
    use AdminAgentQualityTrait;
}
