<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Agents\WebSearch;

use DDD\Presentation\Api\Agents\WebSearch\Controller\WebResearchRoutesTrait;

/** A host controller that mounts the web research routes and keeps the package's access hook. */
class WebResearchRoutesDefaultFixtureController
{
    use WebResearchRoutesTrait;
}
