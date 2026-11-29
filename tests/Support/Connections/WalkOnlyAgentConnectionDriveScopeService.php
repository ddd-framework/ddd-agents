<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Services\Connections\AgentConnectionDriveScopeService;

/** Never reads the folder tree below the roots: every search hit is decided by the walk up its parents */
class WalkOnlyAgentConnectionDriveScopeService extends AgentConnectionDriveScopeService
{
    public const int MAXIMUM_TREE_LISTING_CALLS = 0;
}
