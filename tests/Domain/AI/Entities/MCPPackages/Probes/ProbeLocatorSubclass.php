<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\MCPPackages\Probes;

use DDD\Infrastructure\Services\DDDService;

/** An application's service locator (a subclass of DDDService), as a tool parameter must never take it. */
class ProbeLocatorSubclass extends DDDService
{
}
