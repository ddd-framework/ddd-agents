<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Agents\WebSearch;

use DDD\Presentation\Api\Agents\WebSearch\Controller\WebResearchRoutesTrait;

/** A host controller whose access hook admits every caller and counts how often it was asked. */
class WebResearchRoutesAllowingFixtureController
{
    use WebResearchRoutesTrait;

    public int $accessChecks = 0;

    protected function throwForbiddenUnlessWebResearchAccessAllowed(): void
    {
        $this->accessChecks++;
    }
}
